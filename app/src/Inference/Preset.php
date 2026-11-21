<?php

namespace App\Inference;

use App\Entity\Connection;

/**
 * Starting values for a connection to a well-known inference service.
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
        /** Key of the PlatformType connections from this preset use. */
        public string $type = OpenAiCompatiblePlatformType::KEY,
    ) {
    }

    /** Fills a new connection's endpoint settings from this preset. */
    public function applyTo(Connection $connection): Connection
    {
        return $connection->setPreset($this->key)->setType($this->type)->setName($this->label)->setBaseUrl($this->baseUrl)
            ->setApiKey($this->apiKeyVariable ? '${'.$this->apiKeyVariable.'}' : null)
            ->setAuthHeader($this->authHeader)->setAuthScheme($this->authScheme);
    }
}
