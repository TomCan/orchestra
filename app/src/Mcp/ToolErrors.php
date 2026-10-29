<?php

namespace App\Mcp;

use Mcp\Exception\ToolCallException;

/**
 * The MCP server only shows a model the message of a ToolCallException; any other exception becomes an opaque
 * "Error while executing tool". The application's own validation errors are meant for the model, so they pass through.
 * Unexpected failures stay opaque on purpose.
 */
final class ToolErrors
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
            throw new ToolCallException($e->getMessage(), 0, $e);
        }
    }
}
