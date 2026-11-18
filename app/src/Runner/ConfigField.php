<?php

namespace App\Runner;

/**
 * Describes one adapter setting so the hire form and validation can be generated from it.
 */
final readonly class ConfigField
{
    /**
     * @param 'text'|'integer'|'choice' $type
     * @param array<string, string>     $choices label => value, for 'choice'
     */
    public function __construct(
        public string $name,
        public string $label,
        public string $type = 'text',
        public bool $required = false,
        public string|int|null $default = null,
        public array $choices = [],
        public ?string $help = null,
        /** For an optional 'choice': the label of the empty option (none when null). */
        public ?string $placeholder = null,
    ) {
    }
}
