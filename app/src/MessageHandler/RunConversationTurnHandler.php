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

        try {
            $result = $this->runners->get($agent->getAdapter())->run(new RunContext(
                $agent,
                $this->prompts->build($agent),
                $last->getContent(),
                null,
                array_values(array_filter($messages, static fn ($m) => !\in_array($m->getRole(), [MessageRole::Notice, MessageRole::Artifact], true))),
                $conversation->getSessionId(),
                $conversation->getTask()?->getProject(),
            ));
        } catch (\Throwable $e) {
            $result = null;
            $error = $e->getMessage();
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
        $conversation->setStatus(ConversationStatus::Idle);
        $this->em->flush();
    }
}
