<?php

namespace App\Inference;

/**
 * Replaces `${VARNAME}` in a setting. Explicit variables (those of a connection, later also of a project) win over the process environment.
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

    /**
     * Resolves a set of variable definitions, such as a connection's: each value may refer to the process environment,
     * to `$variables` and to the definitions before it.
     *
     * @param array<string, string> $definitions name => unresolved value, in order
     * @param array<string, string> $variables   values that win over the definitions (e.g. a project's)
     *
     * @return array<string, string> the definitions resolved, overridden by `$variables` where both define a name
     */
    public function resolveAll(array $definitions, array $variables = []): array
    {
        $resolved = [];
        foreach ($definitions as $name => $value) {
            $resolved[$name] = $variables[$name] ?? $this->resolve($value, $variables + $resolved);
        }

        return $resolved;
    }
}
