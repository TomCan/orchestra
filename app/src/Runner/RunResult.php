<?php

namespace App\Runner;

final readonly class RunResult
{
    public function __construct(
        public RunStatus $status,
        public ?string $output = null,
        public ?string $error = null,
        public ?string $sessionId = null,
        public ?float $costUsd = null,
        public ?int $inputTokens = null,
        public ?int $outputTokens = null,
        public int $durationMs = 0,
    ) {
    }
}
