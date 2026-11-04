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

        $messages = $conversation->getMessages()->toArray();
        $last = array_pop($messages);
        if (null === $last || MessageRole::User !== $last->getRole()) {
            $conversation->setStatus(ConversationStatus::Idle);
            $this->em->flush();

            return;
        }
        $agent = $conversation->getAgent();

        // Progress is saved as it happens (throttled) so the owner sees what the agent is doing, and whether the worker is still alive.
        $conversation->beginRun();
        $this->em->flush();
        $lastFlush = hrtime(true);
        $onEvent = function (string $type, string $message) use ($conversation, &$lastFlush): void {
            'heartbeat' === $type ? $conversation->heartbeat() : $conversation->logActivity($type, $message);
            if (hrtime(true) - $lastFlush >= 1_000_000_000) {
                $this->em->flush();
                $lastFlush = hrtime(true);
            }
        };

        try {
            $result = $this->runners->get($agent->getAdapter())->run(new RunContext(
                $agent,
                $this->prompts->build($agent),
                $last->getContent(),
                $onEvent,
                array_values(array_filter($messages, static fn ($m) => !\in_array($m->getRole(), [MessageRole::Notice, MessageRole::Artifact], true))),
                $conversation->getSessionId(),
                $conversation->getTask()?->getProject(),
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
        if (RunStatus::Succeeded === $result?->status && '' !== trim((string) $result->output)) {
            $conversation->addMessage(MessageRole::Agent, trim((string) $result->output))
                ->withRunStats($result->costUsd, $result->durationMs);
        } else {
            $reason = $error ?? $result->error ?? 'The agent returned no answer.';
            $prefix = RunStatus::Parked === $result?->status ? 'Paused by a usage limit, send your message again later: ' : 'The run failed: ';
            $conversation->addMessage(MessageRole::Notice, $prefix.$reason);
        }
        $conversation->endRun()->setStatus(ConversationStatus::Idle);
        $this->em->flush();
    }
}
