<?php

namespace App\Inference;

use App\Plugin\PluginRegistry;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * `presets/*.yaml` of enabled plugins, keyed `<plugin>-<file>` (a connection stores the key in a 40 character column).
 *
 *     label: Acme AI
 *     base_url: https://api.acme.ai/v1
 *     api_key_variable: ACME_API_KEY   # optional
 *     auth_header: Authorization       # optional
 *     auth_scheme: Bearer              # optional, null = send the bare key
 *     type: openai_compatible          # optional, key of a platform type
 */
final class PluginPresetProvider implements PresetProvider
{
    public function __construct(private readonly PluginRegistry $plugins)
    {
    }

    public function presets(): array
    {
        $presets = [];
        foreach ($this->plugins->enabled() as $plugin) {
            foreach (glob($plugin->path.'/presets/*.yaml') ?: [] as $file) {
                $stem = basename($file, '.yaml');
                $key = $plugin->manifest->name.'-'.$stem;
                if (is_link($file) || !preg_match('/^[a-z0-9][a-z0-9-]*$/', $stem) || strlen($key) > 40) {
                    continue;
                }
                try {
                    $presets[] = $this->parse((string) file_get_contents($file), $key);
                } catch (\InvalidArgumentException|ParseException) {
                }
            }
        }

        return $presets;
    }

    /** @throws \InvalidArgumentException|ParseException */
    private function parse(string $yaml, string $key): Preset
    {
        $d = Yaml::parse($yaml);
        if (!is_array($d) || !is_string($d['label'] ?? null) || '' === trim($d['label'])) {
            throw new \InvalidArgumentException('"label" is required.');
        }
        $baseUrl = $d['base_url'] ?? '';
        if (!is_string($baseUrl) || !preg_match('~^(https?://|\$\{)~', $baseUrl)) {
            throw new \InvalidArgumentException('"base_url" must be an http(s) URL.');
        }
        foreach (['api_key_variable', 'auth_header', 'auth_scheme', 'type'] as $optional) {
            if (isset($d[$optional]) && !is_string($d[$optional])) {
                throw new \InvalidArgumentException(sprintf('"%s" must be a string.', $optional));
            }
        }
        if (isset($d['api_key_variable']) && !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $d['api_key_variable'])) {
            throw new \InvalidArgumentException('"api_key_variable" must be a variable name.');
        }
        if (isset($d['auth_header']) && !preg_match('/^[A-Za-z0-9-]+$/', $d['auth_header'])) {
            throw new \InvalidArgumentException('"auth_header" is not a valid header name.');
        }

        return new Preset(
            key: $key,
            label: trim($d['label']),
            baseUrl: $baseUrl,
            apiKeyVariable: $d['api_key_variable'] ?? null,
            authHeader: $d['auth_header'] ?? 'Authorization',
            authScheme: array_key_exists('auth_scheme', $d) ? $d['auth_scheme'] : 'Bearer',
            type: $d['type'] ?? OpenAiCompatiblePlatformType::KEY,
        );
    }
}
