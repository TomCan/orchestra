<?php

namespace App\Skill;

use App\Plugin\PluginRegistry;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * `mcp_servers/*.yaml` of enabled plugins. Either a local process or a remote server:
 *
 *     description: Search the web          # shown to the owner; required
 *     command: npx                         # local process ...
 *     args: [-y, some-search-mcp]
 *     env: {SEARCH_KEY: "${SEARCH_KEY}"}
 *
 *     url: https://example.com/mcp         # ... or remote server
 *     headers: {Authorization: "Bearer ${TOKEN}"}
 */
final class PluginToolSkillProvider implements ToolSkillProvider
{
    public function __construct(private readonly PluginRegistry $plugins)
    {
    }

    public function toolSkills(): array
    {
        $skills = [];
        foreach ($this->plugins->enabled() as $plugin) {
            foreach (glob($plugin->path.'/mcp_servers/*.yaml') ?: [] as $file) {
                $stem = basename($file, '.yaml');
                if (is_link($file) || !preg_match('/^[a-z0-9][a-z0-9-]*$/', $stem)) {
                    continue;
                }
                try {
                    $d = Yaml::parse((string) file_get_contents($file));
                    $skills[] = new ToolSkill($plugin->manifest->name.'/'.$stem, $stem, $this->description($d), $plugin->manifest->name, $this->server($d, $plugin->path));
                } catch (\InvalidArgumentException|ParseException) {
                }
            }
        }

        return $skills;
    }

    private function description(mixed $d): string
    {
        if (!is_array($d) || !is_string($d['description'] ?? null) || '' === trim($d['description'])) {
            throw new \InvalidArgumentException('"description" is required.');
        }

        return trim($d['description']);
    }

    /** @throws \InvalidArgumentException */
    private function server(array $d, string $pluginDir): McpServer
    {
        $command = $d['command'] ?? null;
        $url = $d['url'] ?? null;
        if ((null === $command) === (null === $url)) {
            throw new \InvalidArgumentException('Give either "command" or "url".');
        }
        $strings = static fn (mixed $v): bool => is_array($v) && !array_filter($v, static fn ($x) => !is_string($x));
        $args = $d['args'] ?? [];
        $env = $d['env'] ?? [];
        $headers = $d['headers'] ?? [];
        if (null !== $command && (!is_string($command) || '' === trim($command) || !$strings($args) || !array_is_list($args) || !$strings($env) || [] !== $headers)) {
            throw new \InvalidArgumentException('A local server takes a "command" string, "args" (list) and "env" (map of strings).');
        }
        if (null !== $url && (!is_string($url) || !preg_match('~^(https?://|\$\{)~', $url) || !$strings($headers) || [] !== $args || [] !== $env)) {
            throw new \InvalidArgumentException('A remote server takes an http(s) "url" and "headers" (map of strings).');
        }

        return new McpServer($pluginDir, $command, $args, $env, $url, $headers);
    }
}
