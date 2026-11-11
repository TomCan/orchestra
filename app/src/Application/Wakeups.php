<?php

namespace App\Application;

use App\Entity\Conversation;
use App\Entity\Wakeup;
use App\Repository\ConversationRepository;
use App\Repository\WakeupRepository;
use App\Security\CurrentAgent;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Wake-ups as seen by agents: one-shot reminders an agent sets for itself, shared by the MCP tools and native agent tools.
 * Every method returns JSON text for the model; invalid input raises, which the tool layer reports as a tool error.
 */
final class Wakeups
{
    public const MAX_PENDING = 20;
    public const MAX_MESSAGE_LENGTH = 2000;
    public const MAX_DAYS_AHEAD = 365;

    public function __construct(
        private readonly CurrentAgent $currentAgent,
        private readonly EntityManagerInterface $em,
        private readonly WakeupRepository $wakeups,
        private readonly ConversationRepository $conversations,
    ) {
    }

    /**
     * @param string $at     ISO 8601 with an explicit UTC offset or "Z", e.g. 2026-11-12T09:00:00+01:00
     * @param string $target "current" delivers to the conversation this run belongs to; "new" starts a fresh conversation
     */
    public function schedule(string $at, string $message, string $target = 'current'): string
    {
        $agent = $this->currentAgent->require();
        $message = trim($message);
        if ('' === $message) {
            throw new \InvalidArgumentException('The message must not be empty: it is all the agent will have when it wakes up.');
        }
        if (mb_strlen($message) > self::MAX_MESSAGE_LENGTH) {
            throw new \InvalidArgumentException(sprintf('The message is too long (%d characters, at most %d).', mb_strlen($message), self::MAX_MESSAGE_LENGTH));
        }

        $runAt = $this->parseTime($at);
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        if ($runAt <= $now) {
            throw new \InvalidArgumentException(sprintf('The time must be in the future; it is now %s.', $now->format('Y-m-d\TH:i:s\Z')));
        }
        if ($runAt > $now->modify('+'.self::MAX_DAYS_AHEAD.' days')) {
            throw new \InvalidArgumentException(sprintf('The time is too far ahead; wake-ups can be set at most %d days out.', self::MAX_DAYS_AHEAD));
        }

        $conversation = match ($target) {
            'current' => $this->currentConversation(),
            'new' => null,
            default => throw new \InvalidArgumentException('target must be "current" or "new".'),
        };

        if ($this->wakeups->countPendingFor($agent) >= self::MAX_PENDING) {
            throw new \LogicException(sprintf('You already have %d pending wake-ups; cancel one before scheduling another.', self::MAX_PENDING));
        }

        $wakeup = new Wakeup($agent, $runAt, $message, $conversation);
        $this->em->persist($wakeup);
        $this->em->flush();

        return $this->json($this->data($wakeup));
    }

    /** The caller's pending wake-ups, soonest first. */
    public function list(): string
    {
        $agent = $this->currentAgent->require();

        return $this->json(array_map($this->data(...), $this->wakeups->pendingFor($agent)));
    }

    /** Only the caller's own pending wake-ups can be cancelled. */
    public function cancel(int $id): string
    {
        $agent = $this->currentAgent->require();
        $wakeup = $this->wakeups->find($id);
        // Another agent's wake-up is reported like a missing one, so ids do not leak.
        if (null === $wakeup || $wakeup->getAgent()->getId() !== $agent->getId()) {
            throw new \InvalidArgumentException(sprintf('No wake-up with id %d.', $id));
        }
        if (!$this->wakeups->cancel($wakeup)) {
            throw new \LogicException(sprintf('Wake-up %d is no longer pending.', $id));
        }
        $this->em->refresh($wakeup);

        return $this->json($this->data($wakeup));
    }

    private function currentConversation(): Conversation
    {
        $id = $this->currentAgent->conversationId()
            ?? throw new \LogicException('This run is not tied to a conversation; use target "new" instead.');
        $conversation = $this->conversations->find($id);
        if (null === $conversation || $conversation->getAgent()->getId() !== $this->currentAgent->require()->getId()) {
            throw new \LogicException('The current conversation is no longer available; use target "new" instead.');
        }

        return $conversation;
    }

    private function parseTime(string $at): \DateTimeImmutable
    {
        $at = trim($at);
        $expected = 'Use ISO 8601 with an explicit offset, e.g. 2026-11-12T09:00:00+01:00 or 2026-11-12T08:00:00Z.';
        // The offset is required: guessing the owner's timezone is how wake-ups end up an hour or a day off.
        if (!preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:?\d{2})$/i', $at)) {
            throw new \InvalidArgumentException(sprintf('Unrecognised time "%s". %s', $at, $expected));
        }
        try {
            $time = new \DateTimeImmutable($at);
        } catch (\Exception) {
            throw new \InvalidArgumentException(sprintf('Unrecognised time "%s". %s', $at, $expected));
        }
        // Rolled-over dates such as February 30th would be silently moved; refuse them.
        if (!str_starts_with($time->format('Y-m-d'), substr($at, 0, 10))) {
            throw new \InvalidArgumentException(sprintf('"%s" is not a valid date. %s', $at, $expected));
        }

        return $time->setTimezone(new \DateTimeZone('UTC'));
    }

    /** @return array<string, mixed> */
    private function data(Wakeup $wakeup): array
    {
        return [
            'id' => $wakeup->getId(),
            'runAt' => $wakeup->getRunAt()->format('Y-m-d\TH:i:s\Z'),
            'message' => $wakeup->getMessage(),
            'status' => $wakeup->getStatus()->value,
            'target' => null !== $wakeup->getConversation() ? 'current' : 'new',
            'conversationId' => $wakeup->getConversation()?->getId(),
            'taskId' => $wakeup->getTask()?->getId(),
        ];
    }

    private function json(mixed $data): string
    {
        return json_encode($data, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
    }
}
