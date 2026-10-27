<?php

namespace App\Runner;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

final class RunnerRegistry
{
    /** @var array<string, AgentRunner> */
    private array $runners = [];

    /**
     * @param iterable<AgentRunner> $runners
     */
    public function __construct(#[AutowireIterator('app.agent_runner')] iterable $runners)
    {
        foreach ($runners as $runner) {
            $this->runners[$runner::key()] = $runner;
        }
    }

    public function get(string $key): AgentRunner
    {
        return $this->runners[$key] ?? throw new \InvalidArgumentException(sprintf('Unknown adapter "%s", expected one of: %s', $key, implode(', ', array_keys($this->runners))));
    }

    /**
     * @return array<string, AgentRunner>
     */
    public function all(): array
    {
        return $this->runners;
    }
}
