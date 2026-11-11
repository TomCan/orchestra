<?php

namespace App\Security;

use App\Entity\Agent;
use App\Repository\AgentRepository;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * The agent on whose behalf a tool is being called.
 * Over MCP that is the agent the run token was issued to; for native agents the runner declares it with runAs().
 */
final class CurrentAgent
{
    private ?Agent $declared = null;
    private ?int $declaredConversation = null;

    public function __construct(
        private readonly TokenStorageInterface $tokens,
        private readonly AgentRepository $agents,
    ) {
    }

    public function get(): ?Agent
    {
        if (null !== $this->declared) {
            return $this->declared;
        }
        $user = $this->tokens->getToken()?->getUser();

        return $user instanceof AgentUser ? $this->agents->find($user->agentId) : null;
    }

    /**
     * The conversation the current run belongs to, when known (a run token issued for one, or a native run).
     */
    public function conversationId(): ?int
    {
        if (null !== $this->declared) {
            return $this->declaredConversation;
        }
        $user = $this->tokens->getToken()?->getUser();

        return $user instanceof AgentUser ? $user->conversationId : null;
    }

    public function require(): Agent
    {
        return $this->get() ?? throw new \LogicException('This tool can only be used by an agent.');
    }

    /**
     * @template T
     *
     * @param \Closure(): T $work
     *
     * @return T
     */
    public function runAs(Agent $agent, \Closure $work, ?int $conversationId = null): mixed
    {
        $previous = [$this->declared, $this->declaredConversation];
        $this->declared = $agent;
        $this->declaredConversation = $conversationId;
        try {
            return $work();
        } finally {
            [$this->declared, $this->declaredConversation] = $previous;
        }
    }
}
