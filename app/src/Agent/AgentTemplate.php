<?php

namespace App\Agent;

/**
 * A pre-filled agent for the hire form. Still an ordinary agent once created.
 */
final readonly class AgentTemplate
{
    public function __construct(
        public string $key,
        public string $label,
        public string $name,
        public string $title,
        public string $responsibilities,
        public string $instructions,
        /** Opening message prefilled when starting the first conversation with an agent hired from this template. */
        public string $kickoff = '',
    ) {
    }
}
