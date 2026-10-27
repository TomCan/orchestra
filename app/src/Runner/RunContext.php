<?php

namespace App\Runner;

use App\Entity\Agent;

final readonly class RunContext
{
    /**
     * @param \Closure(string $type, string $message): void|null $onEvent progress sink (type: model, tool_call, message, ...)
     */
    public function __construct(
        public Agent $agent,
        public string $systemPrompt,
        public string $prompt,
        public ?\Closure $onEvent = null,
    ) {
    }

    public function emit(string $type, string $message): void
    {
        ($this->onEvent)?->__invoke($type, $message);
    }
}
