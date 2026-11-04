<?php

namespace App\Inference;

/**
 * Replaces `${VARNAME}` in a setting. Explicit variables (later: those of a project) win over the process environment.
 */
final class EnvResolver
{
    /**
     * @param array<string, string> $variables
     *
     * @throws \RuntimeException when a referenced variable is not defined anywhere
     */
    public function resolve(string $value, array $variables = []): string
    {
        return preg_replace_callback('/\$\{([A-Za-z_][A-Za-z0-9_]*)\}/', function (array $m) use ($variables): string {
            $name = $m[1];
            $found = $variables[$name] ?? $_SERVER[$name] ?? $_ENV[$name] ?? getenv($name);

            return \is_string($found) ? $found : throw new \RuntimeException(sprintf('Variable ${%s} is not defined.', $name));
        }, $value) ?? $value;
    }
}
