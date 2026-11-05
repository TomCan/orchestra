<?php

namespace App\Skill;

use App\Entity\Agent;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Copies an agent's assigned skills into `<dir>/.claude/skills`, where Claude Code picks up skills natively.
 * Only used for directories Orchestra owns (the per-agent directory), never a user-chosen working directory.
 */
class SkillMaterializer
{
    public function __construct(private readonly SkillRegistry $registry)
    {
    }

    public function sync(Agent $agent, string $dir): void
    {
        $fs = new Filesystem();
        $target = rtrim($dir, '/').'/.claude/skills';
        $fs->remove($target);
        $all = $this->registry->all();
        foreach ($agent->getSkills() as $key) {
            if (isset($all[$key])) {
                $fs->mirror($all[$key]->path, $target.'/'.str_replace('/', '-', $key));
            }
        }
    }
}
