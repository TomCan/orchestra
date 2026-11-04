<?php

namespace App\Application;

use App\Entity\Agent;
use App\Entity\Conversation;
use App\Entity\ConversationStatus;
use App\Entity\MessageRole;
use App\Entity\Task;
use App\Message\RunConversationTurn;
use App\Repository\ConversationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Use cases on conversations: the owner talks, the agent answers asynchronously.
 * With a human there is no answer: the thread just collects remarks.
 */
final class Conversations
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ConversationRepository $conversations,
        private readonly MessageBusInterface $bus,
    ) {
    }

    public function start(Agent $agent, string $message, ?Task $task = null, ?string $title = null): Conversation
    {
        $conversation = new Conversation($agent, $title ?? $message, $task);
        $this->em->persist($conversation);
        $this->em->flush();

        // A human's conversation is a notebook for remarks: it starts empty, and nobody answers.
        if ($agent->isHuman()) {
            return $conversation;
        }

        if (!$this->say($conversation, $message)) {
            throw new \LogicException('A new conversation cannot be busy.');
        }

        return $conversation;
    }

    /**
     * Returns false (and stores nothing) while the agent is still answering the previous message.
     */
    public function say(Conversation $conversation, string $message): bool
    {
        if ($conversation->getAgent()->isHuman()) {
            $conversation->addMessage(MessageRole::User, trim($message));
            $this->em->flush();

            return true;
        }
        if (!$this->conversations->claim($conversation)) {
            return false;
        }
        $this->em->refresh($conversation);
        $conversation->addMessage(MessageRole::User, trim($message));
        $this->em->flush();

        $this->bus->dispatch(new RunConversationTurn((int) $conversation->getId()));

        return true;
    }

    /**
     * Gives up on a run that seems stuck (worker died, queue not consumed) so the owner can write again.
     * If the worker is in fact still going, its late answer is discarded.
     */
    public function stopWaiting(Conversation $conversation): void
    {
        if (ConversationStatus::Working !== $conversation->getStatus()) {
            return;
        }
        $conversation->endRun()->setStatus(ConversationStatus::Idle);
        $conversation->addMessage(MessageRole::Notice, 'Stopped waiting for '.$conversation->getAgent()->getName().'; the run may have crashed. Send your message again to retry.');
        $this->em->flush();
    }
}
