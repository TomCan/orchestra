<?php

namespace App\Security;

use Symfony\Component\Security\Core\User\UserInterface;

/** The authenticated caller of the MCP server: an agent, identified by its id. */
final readonly class AgentUser implements UserInterface
{
    public function __construct(public int $agentId, public ?int $conversationId = null)
    {
    }

    public function getUserIdentifier(): string
    {
        return (string) $this->agentId;
    }

    public function getRoles(): array
    {
        return ['ROLE_AGENT'];
    }
}
