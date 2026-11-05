<?php

namespace Orchestra\ExamplePlugin;

use App\Runner\AgentRunner;
use App\Runner\RunContext;
use App\Runner\RunResult;
use App\Runner\RunStatus;

/** A harness that answers with the prompt it received. Handy to test conversations and tasks without a model. */
final class EchoRunner implements AgentRunner
{
    public static function key(): string
    {
        return 'example_echo';
    }

    public function label(): string
    {
        return 'Echo (example plugin)';
    }

    public function configFields(): array
    {
        return [];
    }

    public function run(RunContext $context): RunResult
    {
        return new RunResult(RunStatus::Succeeded, output: sprintf('%s heard: %s', $context->agent->getName(), $context->prompt));
    }
}
