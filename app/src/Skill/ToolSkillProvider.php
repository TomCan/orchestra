<?php

namespace App\Skill;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/** Extension port: contributes tool skills. Implemented by plugins (data plugins through `mcp_servers/`). */
#[AutoconfigureTag('app.tool_skill_provider')]
interface ToolSkillProvider
{
    /** @return list<ToolSkill> */
    public function toolSkills(): array;
}
