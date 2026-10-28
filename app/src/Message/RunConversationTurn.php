<?php

namespace App\Message;

/**
 * The owner's latest message in this conversation is waiting for the agent's reply.
 */
final readonly class RunConversationTurn
{
    public function __construct(public int $conversationId)
    {
    }
}
