<?php

namespace App\Runner;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Builds the Claude Code permission settings for a run from JSON files in config/permissions:
 * base.json and roles/<profile>.json. Rules are merged (union); Claude Code itself lets any deny
 * rule beat an allow rule.
 */
final class PermissionPolicy
{
    public function __construct(
        #[Autowire('%kernel.project_dir%/config/permissions')]
        private readonly string $dir,
    ) {
    }

    /**
     * @return array<string, string> label => profile key, for the hire form
     */
    public function profileChoices(): array
    {
        $choices = [];
        foreach (glob($this->dir.'/roles/*.json') ?: [] as $file) {
            $key = basename($file, '.json');
            $choices[(string) ($this->read($file)['label'] ?? ucfirst($key))] = $key;
        }
        ksort($choices);

        return $choices;
    }

    /**
     * @return array{permissions: array{allow: list<string>, deny: list<string>, additionalDirectories: list<string>}}
     */
    public function settings(?string $profile): array
    {
        $layers = [$this->read($this->dir.'/base.json')];
        if (null !== $profile && '' !== $profile) {
            $layers[] = $this->read($this->dir.'/roles/'.$this->safeName($profile).'.json', required: true);
        }

        $merged = ['allow' => [], 'deny' => [], 'additionalDirectories' => []];
        foreach ($layers as $layer) {
            foreach ($merged as $key => $values) {
                $merged[$key] = array_values(array_unique([...$values, ...($layer[$key] ?? [])]));
            }
        }

        return ['permissions' => $merged];
    }

    private function safeName(string $name): string
    {
        if (!preg_match('/^[a-z0-9_-]+$/i', $name)) {
            throw new \InvalidArgumentException(sprintf('Invalid permission profile "%s".', $name));
        }

        return $name;
    }

    /**
     * @return array<string, mixed>
     */
    private function read(string $file, bool $required = false): array
    {
        if (!is_file($file)) {
            if ($required) {
                throw new \InvalidArgumentException(sprintf('Permission profile file "%s" not found.', basename($file)));
            }

            return [];
        }

        return json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
    }
}
