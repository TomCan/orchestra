<?php

namespace App\Application;

use App\Entity\Agent;
use App\Security\CurrentAgent;
use App\Skill\Skill;
use App\Skill\SkillRegistry;

/**
 * Lets an agent load the instruction skills it has been assigned, shared by the MCP tools and native agent tools.
 * An agent can only read skills assigned to it.
 */
final class Skills
{
    public function __construct(
        private readonly SkillRegistry $registry,
        private readonly CurrentAgent $currentAgent,
    ) {
    }

    public function load(string $key): string
    {
        $skill = $this->assigned($key);
        $out = '# '.$skill->name."\n\n".$this->registry->body($skill);
        if ($files = $this->registry->files($skill)) {
            $out .= "\n\n---\nFiles in this skill (read with read_skill_file): ".implode(', ', $files);
        }

        return $out;
    }

    public function readFile(string $key, string $path): string
    {
        return $this->registry->read($this->assigned($key), $path);
    }

    /**
     * @return list<Skill> the agent's assigned skills that are currently installed
     */
    public function forAgent(Agent $agent): array
    {
        $all = $this->registry->all();

        return array_values(array_filter(array_map(static fn (string $key) => $all[$key] ?? null, $agent->getSkills())));
    }

    private function assigned(string $key): Skill
    {
        $agent = $this->currentAgent->require();
        $skill = in_array($key, $agent->getSkills(), true) ? $this->registry->get($key) : null;

        return $skill ?? throw new \InvalidArgumentException(sprintf('You have no skill "%s". Your skills: %s.', $key, implode(', ', $agent->getSkills()) ?: 'none'));
    }
}
