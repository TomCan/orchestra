<?php

namespace App\Application;

use App\Entity\Agent;
use App\Entity\Conversation;
use App\Entity\MessageRole;
use App\Entity\Task;
use App\Message\RunConversationTurn;
use App\Repository\ConversationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Use cases on conversations: the owner talks, the agent answers asynchronously.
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
        if (!$this->conversations->claim($conversation)) {
            return false;
        }
        $this->em->refresh($conversation);
        $conversation->addMessage(MessageRole::User, trim($message));
        $this->em->flush();

        $this->bus->dispatch(new RunConversationTurn((int) $conversation->getId()));

        return true;
    }
}
