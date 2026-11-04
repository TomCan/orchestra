<?php

namespace App\Inference;

/**
 * Starting values for a connection to a well-known OpenAI-compatible service.
 */
final readonly class Preset
{
    public function __construct(
        public string $key,
        public string $label,
        public string $baseUrl = '',
        /** Suggested variable for the key, prefilled as ${NAME}; null when the service needs no key. */
        public ?string $apiKeyVariable = null,
        public string $authHeader = 'Authorization',
        public ?string $authScheme = 'Bearer',
    ) {
    }
}
