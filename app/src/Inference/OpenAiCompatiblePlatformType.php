<?php

namespace App\Inference;

use Symfony\AI\Platform\Bridge\Generic\Factory;
use Symfony\AI\Platform\PlatformInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Any service that speaks the OpenAI chat-completions API (OpenAI, Hugging Face, OpenRouter, Ollama, ...). */
final class OpenAiCompatiblePlatformType implements PlatformType
{
    public const KEY = 'openai_compatible';

    public static function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return 'OpenAI-compatible (chat completions)';
    }

    public function create(ResolvedConnection $connection, HttpClientInterface $httpClient): PlatformInterface
    {
        $headers = $connection->headers;
        if (null !== $connection->apiKey) {
            $headers[$connection->authHeader] = trim($connection->authScheme.' '.$connection->apiKey);
        }

        return Factory::createPlatform(
            $connection->baseUrl,
            httpClient: $httpClient->withOptions(['headers' => $headers]),
            supportsEmbeddings: false,
            completionsPath: '/chat/completions',
            name: $connection->name,
        );
    }
}
