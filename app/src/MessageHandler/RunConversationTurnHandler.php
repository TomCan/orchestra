<?php

namespace App\MessageHandler;

use App\Application\SystemPromptBuilder;
use App\Entity\Conversation;
use App\Entity\ConversationStatus;
use App\Entity\MessageRole;
use App\Message\RunConversationTurn;
use App\Runner\RunContext;
use App\Runner\RunnerRegistry;
use App\Runner\RunStatus;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class RunConversationTurnHandler
{
    /** Slack after the harness's reset time, so the retry does not land a moment too early. */
    private const RESUME_MARGIN = 'PT1M';
    /** Without a reset time: 15 minutes, doubling per consecutive park, at most 4 hours. */
    private const BACKOFF_MINUTES = 15;
    private const BACKOFF_MAX_MINUTES = 240;
    /** Progress (and the streamed draft) is saved at most this often; the page polls about once a second. */
    private const FLUSH_INTERVAL_NS = 500_000_000;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly RunnerRegistry $runners,
        private readonly SystemPromptBuilder $prompts,
    ) {
    }

    public function __invoke(RunConversationTurn $turn): void
    {
        $conversation = $this->em->find(Conversation::class, $turn->conversationId);
        if (null === $conversation || ConversationStatus::Working !== $conversation->getStatus()) {
            return;
        }

        // The owner's messages since the agent last spoke: more than one when they wrote again while a retry was pending.
        $messages = $conversation->getMessages()->toArray();
        $pending = [];
        while ($messages && MessageRole::User === end($messages)->getRole()) {
            array_unshift($pending, array_pop($messages));
        }
        if (!$pending) {
            $conversation->unpark()->setStatus(ConversationStatus::Idle);
            $this->em->flush();

            return;
        }
        $agent = $conversation->getAgent();

        // Progress is saved as it happens (throttled) so the owner sees what the agent is doing, and whether the worker is still alive.
        $conversation->beginRun();
        $this->em->flush();
        $lastFlush = hrtime(true);
        // 'delta' and 'draft_reset' carry the reply as it is written, the page polls it (conversation_live).
        $onEvent = function (string $type, string $message) use ($conversation, &$lastFlush): void {
            match ($type) {
                'heartbeat' => $conversation->heartbeat(),
                'delta' => $conversation->appendDraft($message),
                'draft_reset' => $conversation->resetDraft(),
                default => $conversation->logActivity($type, $message),
            };
            if (hrtime(true) - $lastFlush >= self::FLUSH_INTERVAL_NS) {
                $this->em->flush();
                $lastFlush = hrtime(true);
            }
        };

        try {
            $result = $this->runners->get($agent->getAdapter())->run(new RunContext(
                $agent,
                $this->prompts->build($agent),
                implode("\n\n", array_map(static fn ($m) => $m->getContent(), $pending)),
                $onEvent,
                array_values(array_filter($messages, static fn ($m) => !\in_array($m->getRole(), [MessageRole::Notice, MessageRole::Artifact], true))),
                $conversation->getSessionId(),
                $conversation->getTask()?->getProject(),
                $conversation->getId(),
            ));
        } catch (\Throwable $e) {
            $result = null;
            $error = $e->getMessage();
        }

        // The owner may have stopped waiting while the run was going; then the outcome is dropped.
        $this->em->refresh($conversation);
        if (ConversationStatus::Working !== $conversation->getStatus()) {
            return;
        }

        if (null !== $result?->sessionId) {
            $conversation->setSessionId($result->sessionId);
        }
        if (RunStatus::Parked === $result?->status) {
            // The pending messages stay unanswered at the end of the thread; the scheduler or the owner retries them.
            $conversation->park($this->resumeAt($result->retryAfter, $conversation->getParkCount()), $result->error ?? 'Usage limit reached');
            $this->em->flush();

            return;
        }
        if (RunStatus::Succeeded === $result?->status && '' !== trim((string) $result->output)) {
            $conversation->addMessage(MessageRole::Agent, trim((string) $result->output))
                ->withRunStats($result->costUsd, $result->durationMs);
        } else {
            $conversation->addMessage(MessageRole::Notice, 'The run failed: '.($error ?? $result->error ?? 'The agent returned no answer.'));
        }
        $conversation->endRun()->unpark()->setStatus(ConversationStatus::Idle);
        $this->em->flush();
    }

    private function resumeAt(?\DateTimeImmutable $retryAfter, int $parkCount): \DateTimeImmutable
    {
        $now = new \DateTimeImmutable();
        if (null === $retryAfter) {
            return $now->modify('+'.min(self::BACKOFF_MAX_MINUTES, self::BACKOFF_MINUTES * 2 ** min($parkCount, 8)).' minutes');
        }

        // In the app's timezone: Doctrine stores the wall-clock time without the zone.
        return max($now, $retryAfter)->add(new \DateInterval(self::RESUME_MARGIN))->setTimezone($now->getTimezone());
    }
}
