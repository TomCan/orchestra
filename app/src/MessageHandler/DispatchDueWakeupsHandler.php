<?php

namespace App\MessageHandler;

use App\Application\Conversations;
use App\Entity\AgentStatus;
use App\Entity\MessageRole;
use App\Entity\Wakeup;
use App\Entity\WakeupStatus;
use App\Message\DispatchDueWakeups;
use App\Repository\WakeupRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class DispatchDueWakeupsHandler
{
    /** A busy conversation is retried on each tick (a minute apart) this many times before the wake-up is given up. */
    public const MAX_ATTEMPTS = 10;

    public function __construct(
        private readonly WakeupRepository $wakeups,
        private readonly Conversations $conversations,
        private readonly EntityManagerInterface $em,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function __invoke(DispatchDueWakeups $tick): void
    {
        foreach ($this->wakeups->due(new \DateTimeImmutable()) as $wakeup) {
            try {
                $this->deliver($wakeup);
            } catch (\Throwable $e) {
                // One broken wake-up must not hold back the others.
                $this->logger->error('Wake-up {id} could not be delivered: {error}', ['id' => $wakeup->getId(), 'error' => $e->getMessage(), 'exception' => $e]);
                $this->wakeups->markFailed($wakeup);
            }
        }
    }

    /**
     * Delivers one pending wake-up now, for the scheduler and for the owner's "Wake now".
     * Returns false when it was not delivered: no longer pending, agent inactive, or the conversation still busy (then it stays pending).
     */
    public function deliver(Wakeup $wakeup): bool
    {
        $agent = $wakeup->getAgent();
        if (AgentStatus::Active !== $agent->getStatus()) {
            $this->wakeups->cancel($wakeup);

            return false;
        }

        // The claim is atomic: an overlapping tick, or a cancel that just came in, gets false and leaves it alone.
        if (!$this->wakeups->claim($wakeup)) {
            return false;
        }
        $this->em->refresh($wakeup);

        $message = sprintf('Scheduled wake-up (set %s): %s', $wakeup->getCreatedAt()->format('Y-m-d H:i \U\T\C'), $wakeup->getMessage());
        $conversation = $wakeup->getConversation();
        if (null === $conversation) {
            $this->conversations->start($agent, $message, $wakeup->getTask(), 'Wake-up: '.mb_strimwidth($wakeup->getMessage(), 0, 100, '…'));

            return true;
        }

        if ($this->conversations->say($conversation, $message)) {
            return true;
        }

        // The agent is in the middle of a run: try again on the next tick, up to a limit.
        $wakeup->release();
        if ($wakeup->getAttempts() >= self::MAX_ATTEMPTS) {
            $wakeup->setStatus(WakeupStatus::Failed);
            $conversation->addMessage(MessageRole::Notice, sprintf('A wake-up for this conversation could not be delivered because the agent stayed busy: %s', $wakeup->getMessage()));
        }
        $this->em->flush();

        return false;
    }
}
