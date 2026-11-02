<?php

namespace App\Runner;

use App\Entity\Project;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Builds the Claude Code permission settings for a run from JSON files in config/permissions:
 * base.json and roles/<profile>.json, plus the overrides stored on the project. Rules are merged
 * (union); Claude Code itself lets any deny rule beat an allow rule.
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
    public function settings(?string $profile, ?Project $project = null): array
    {
        $layers = [$this->read($this->dir.'/base.json')];
        if (null !== $profile && '' !== $profile) {
            $layers[] = $this->read($this->dir.'/roles/'.$this->safeName($profile).'.json', required: true);
        }
        if (null !== $project?->getPermissions()) {
            $layers[] = json_decode($project->getPermissions(), true, flags: JSON_THROW_ON_ERROR);
        }

        $merged = ['allow' => [], 'deny' => [], 'additionalDirectories' => []];
        foreach ($layers as $layer) {
            foreach ($merged as $key => $values) {
                $merged[$key] = array_values(array_unique([...$values, ...($layer[$key] ?? [])]));
            }
        }

        return ['permissions' => $merged];
    }

    /**
     * @return string|null an error message when the project overrides are not valid, null when fine or empty
     */
    public static function validateOverrides(?string $json): ?string
    {
        if (null === $json || '' === trim($json)) {
            return null;
        }
        try {
            $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            return 'Not valid JSON: '.$e->getMessage();
        }
        if (!\is_array($data) || array_is_list($data) && [] !== $data) {
            return 'Expected a JSON object like {"allow": [], "deny": [], "additionalDirectories": []}.';
        }
        foreach ($data as $key => $values) {
            if (!\in_array($key, ['allow', 'deny', 'additionalDirectories'], true)) {
                return sprintf('Unknown key "%s"; use allow, deny and additionalDirectories.', $key);
            }
            if (!\is_array($values) || !array_is_list($values) || array_filter($values, static fn ($v) => !\is_string($v) || '' === trim($v))) {
                return sprintf('"%s" must be a list of non-empty strings.', $key);
            }
            if ('additionalDirectories' === $key) {
                continue;
            }
            foreach ($values as $rule) {
                if (!preg_match('/^\w+(\(.+\))?$/', $rule)) {
                    return sprintf('"%s" is not a valid rule in "%s"; use Tool or Tool(specifier), e.g. Bash(composer:*).', $rule, $key);
                }
            }
        }

        return null;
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
