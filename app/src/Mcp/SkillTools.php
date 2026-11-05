<?php

namespace App\Mcp;

use App\Application\Skills;
use Mcp\Capability\Attribute\McpTool;

final class SkillTools
{
    public function __construct(private readonly Skills $skills)
    {
    }

    #[McpTool(name: 'load_skill', description: 'Load the full instructions of one of your skills (use the key from your skill list) and follow them.')]
    public function loadSkill(string $key): string
    {
        return ToolErrors::run(fn () => $this->skills->load($key));
    }

    #[McpTool(name: 'read_skill_file', description: 'Read a file that ships with one of your skills (path relative to the skill folder, as listed after the skill instructions).')]
    public function readSkillFile(string $key, string $path): string
    {
        return ToolErrors::run(fn () => $this->skills->readFile($key, $path));
    }
}
