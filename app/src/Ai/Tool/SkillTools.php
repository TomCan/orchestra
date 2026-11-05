<?php

namespace App\Ai\Tool;

use App\Application\Skills;
use Symfony\AI\Agent\Toolbox\Attribute\AsTool;

#[AsTool('load_skill', 'Load the full instructions of one of your skills (use the key from your skill list) and follow them.', method: 'loadSkill')]
#[AsTool('read_skill_file', 'Read a file that ships with one of your skills, as listed after the skill instructions.', method: 'readSkillFile')]
final class SkillTools
{
    public function __construct(private readonly Skills $skills)
    {
    }

    /** @param string $key skill key, e.g. "web-research/search" */
    public function loadSkill(string $key): string
    {
        return ToolErrors::run(fn () => $this->skills->load($key));
    }

    /**
     * @param string $key  skill key
     * @param string $path file path relative to the skill folder
     */
    public function readSkillFile(string $key, string $path): string
    {
        return ToolErrors::run(fn () => $this->skills->readFile($key, $path));
    }
}
