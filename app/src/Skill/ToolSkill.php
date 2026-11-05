<?php

namespace App\Skill;

/** A tool skill: a set of tools an agent gets by being assigned it. Today always an external MCP server. */
final readonly class ToolSkill
{
    public function __construct(
        /** `<plugin>/<file>`, the identifier agents are assigned. */
        public string $key,
        public string $name,
        public string $description,
        public string $plugin,
        public McpServer $server,
    ) {
    }

    /** Server name under which Claude Code sees it (and prefix of its tool names for native agents). */
    public function alias(): string
    {
        return 'skill-'.preg_replace('/[^A-Za-z0-9_-]+/', '-', str_replace('/', '-', $this->key));
    }
}
