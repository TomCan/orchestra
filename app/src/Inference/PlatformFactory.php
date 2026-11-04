<?php

namespace App\Inference;

use App\Entity\Connection;
use Symfony\AI\Platform\Bridge\Generic\Factory;
use Symfony\AI\Platform\PlatformInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Builds a Symfony AI platform for a connection, with its variables resolved.
 */
final class PlatformFactory
{
    public function __construct(
        private readonly EnvResolver $env,
        private readonly HttpClientInterface $httpClient,
    ) {
    }

    /**
     * @param array<string, string> $variables values for ${NAME} references, taking precedence over the environment
     *
     * @throws \RuntimeException when a variable cannot be resolved
     */
    public function create(Connection $connection, array $variables = []): PlatformInterface
    {
        $headers = [];
        foreach ($connection->headerMap() as $name => $value) {
            $headers[$name] = $this->env->resolve($value, $variables);
        }
        if (null !== $connection->getApiKey()) {
            $key = $this->env->resolve($connection->getApiKey(), $variables);
            if ('' !== $key) {
                $headers[$connection->getAuthHeader()] = trim($connection->getAuthScheme().' '.$key);
            }
        }

        return Factory::createPlatform(
            $this->env->resolve($connection->getBaseUrl(), $variables),
            httpClient: $this->httpClient->withOptions(['headers' => $headers]),
            supportsEmbeddings: false,
            completionsPath: '/chat/completions',
            name: 'connection-'.($connection->getId() ?? 'new'),
        );
    }
}
