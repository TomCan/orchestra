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
        /** Description of the onboarding task assigned to the agent when hired from this template (empty = no onboarding). */
        public string $kickoff = '',
        public string $kickoffTitle = '',
        /** @var list<string> keys of skills assigned to agents hired from this template */
        public array $skills = [],
    ) {
    }
}
