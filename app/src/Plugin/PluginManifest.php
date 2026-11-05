<?php

namespace App\Plugin;

/** The validated content of a plugin's `plugin.yaml`. */
final readonly class PluginManifest
{
    public const FILE = 'plugin.yaml';

    /**
     * @param list<string> $permissions human readable statements shown to the user before install, e.g. "Runs the MCP server `npx foo`"
     */
    public function __construct(
        public string $name,
        public string $version,
        public string $description = '',
        public ?string $author = null,
        public array $permissions = [],
    ) {
    }
}
