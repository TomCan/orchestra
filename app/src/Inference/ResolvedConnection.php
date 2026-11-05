<?php

namespace App\Inference;

/** A connection with every `${VAR}` replaced: what a platform type needs to build a platform. */
final readonly class ResolvedConnection
{
    public function __construct(
        public string $name,
        public string $baseUrl,
        /** null when the connection has no key (or it resolved to nothing). */
        public ?string $apiKey,
        public string $authHeader,
        public ?string $authScheme,
        /** @var array<string, string> extra request headers */
        public array $headers = [],
    ) {
    }
}
