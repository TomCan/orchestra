<?php

namespace App\Ai\Tool;

use Symfony\AI\Agent\Toolbox\Exception\ToolExecutionExceptionInterface;

/**
 * Native agents only get "An error occurred while executing tool" for a failed tool, so the application's own
 * validation errors, which are meant for the model, are rethrown carrying their message as the tool result.
 * Unexpected failures stay opaque on purpose.
 */
final class ToolErrors extends \RuntimeException implements ToolExecutionExceptionInterface
{
    /**
     * @template T
     *
     * @param \Closure(): T $call
     *
     * @return T
     */
    public static function run(\Closure $call): mixed
    {
        try {
            return $call();
        } catch (\InvalidArgumentException|\LogicException $e) {
            throw new self($e->getMessage(), 0, $e);
        }
    }

    public function getToolCallResult(): string
    {
        return 'Error: '.$this->getMessage();
    }
}
