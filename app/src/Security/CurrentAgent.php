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
    public function runAs(Agent $agent, \Closure $work): mixed
    {
        $previous = $this->declared;
        $this->declared = $agent;
        try {
            return $work();
        } finally {
            $this->declared = $previous;
        }
    }
}
