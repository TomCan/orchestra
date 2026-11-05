<?php

namespace App\Skill;

use App\Entity\Agent;
use App\Inference\EnvResolver;
use Symfony\AI\Agent\Toolbox\Toolbox;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/** Builds the toolbox of a native agent: the core tools every agent has, plus the tool skills assigned to it. */
final class ToolboxFactory
{
    /**
     * @param iterable<object> $coreTools #[AsTool] services made available to every native agent
     */
    public function __construct(
        #[AutowireIterator('ai.tool')]
        private readonly iterable $coreTools,
        private readonly ToolSkillRegistry $registry,
        private readonly EnvResolver $env,
    ) {
    }

    public function forAgent(Agent $agent, ?\Closure $onWarning = null): AgentToolbox
    {
        $servers = array_map(
            fn (ToolSkill $skill) => new McpServerToolbox($skill, $this->env),
            $this->registry->resolve($agent->getToolSkills()),
        );

        return new AgentToolbox(new Toolbox($this->coreTools), $servers, $onWarning);
    }
}
