<?php

namespace App\Inference;

use App\Entity\Connection;
use Symfony\AI\Platform\PlatformInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Builds a Symfony AI platform for a connection: resolves its variables and `${VAR}` references, then lets the connection's platform type
 * (see PlatformType) do the rest.
 */
final class PlatformFactory
{
    public function __construct(
        private readonly EnvResolver $env,
        private readonly HttpClientInterface $httpClient,
        private readonly PlatformTypes $types,
    ) {
    }

    /**
     * @param array<string, string> $variables values for ${NAME} references, taking precedence over the environment
     *
     * @throws \RuntimeException when a variable cannot be resolved or the connection type is unknown
     */
    public function create(Connection $connection, array $variables = []): PlatformInterface
    {
        $type = $this->types->get($connection->getType());
        // The connection's own variables are usable in its settings; explicit ones (e.g. a project's) still win.
        $variables = $this->env->resolveAll($connection->variableMap(), $variables) + $variables;

        $headers = [];
        foreach ($connection->headerMap() as $name => $value) {
            $headers[$name] = $this->env->resolve($value, $variables);
        }
        $key = null === $connection->getApiKey() ? '' : $this->env->resolve($connection->getApiKey(), $variables);

        return $type->create(new ResolvedConnection(
            name: 'connection-'.($connection->getId() ?? 'new'),
            baseUrl: $this->env->resolve($connection->getBaseUrl(), $variables),
            apiKey: '' === $key ? null : $key,
            authHeader: $connection->getAuthHeader(),
            authScheme: $connection->getAuthScheme(),
            headers: $headers,
        ), $this->httpClient);
    }
}
