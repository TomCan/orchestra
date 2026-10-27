<?php

namespace App\Runner;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Port to a runtime that executes an agent (Symfony AI native, Claude Code, ...).
 */
#[AutoconfigureTag('app.agent_runner')]
interface AgentRunner
{
    /** Stable identifier stored on Agent::$adapter. */
    public static function key(): string;

    public function label(): string;

    /**
     * @return list<ConfigField>
     */
    public function configFields(): array;

    /**
     * Executes one invocation of the agent. Must not throw for run-level failures; report them in the result.
     */
    public function run(RunContext $context): RunResult;
}
