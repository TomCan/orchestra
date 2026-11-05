<?php

namespace App\Inference;

use Symfony\AI\Platform\Bridge\Anthropic\Factory;
use Symfony\AI\Platform\PlatformInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** The Anthropic Messages API (or an Anthropic-compatible endpoint). The key header settings do not apply: the API takes `x-api-key`. */
final class AnthropicPlatformType implements PlatformType
{
    public const KEY = 'anthropic';

    public static function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return 'Anthropic (Messages API)';
    }

    public function create(ResolvedConnection $connection, HttpClientInterface $httpClient): PlatformInterface
    {
        if (null === $connection->apiKey) {
            throw new \RuntimeException('An Anthropic connection needs an API key.');
        }

        return Factory::createPlatform(
            $connection->apiKey,
            httpClient: $connection->headers ? $httpClient->withOptions(['headers' => $connection->headers]) : $httpClient,
            name: $connection->name,
            // The bridge appends /v1/messages itself.
            baseUrl: preg_replace('~/v1/?$~', '', rtrim($connection->baseUrl, '/')) ?: $connection->baseUrl,
        );
    }
}
