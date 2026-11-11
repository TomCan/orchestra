<?php

namespace App\MessageHandler;

use App\Application\Conversations;
use App\Message\ResumeParkedConversations;
use App\Repository\ConversationRepository;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class ResumeParkedConversationsHandler
{
    public function __construct(
        private readonly ConversationRepository $repository,
        private readonly Conversations $conversations,
    ) {
    }

    public function __invoke(ResumeParkedConversations $tick): void
    {
        $now = new \DateTimeImmutable();
        foreach ($this->repository->findDueForResume($now) as $conversation) {
            $this->conversations->retry($conversation, $now);
        }
    }
}
