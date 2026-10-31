<?php

namespace App\Runner;

/**
 * Stands in for a person: a human "agent" is never run. Work assigned to it waits in the inbox
 * until the person finishes it, which reports back to whoever delegated it.
 */
final class HumanRunner implements AgentRunner
{
    public static function key(): string
    {
        return 'human';
    }

    public function label(): string
    {
        return 'Human (works from the inbox)';
    }

    public function configFields(): array
    {
        return [];
    }

    public function run(RunContext $context): RunResult
    {
        return new RunResult(RunStatus::Failed, error: sprintf('%s is a human and cannot be run; their tasks wait in the inbox.', $context->agent->getName()));
    }
}
