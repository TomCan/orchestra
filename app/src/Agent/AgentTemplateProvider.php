<?php

namespace App\Agent;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/** Extension port: contributes agent templates. Implemented by the app itself and by plugins. */
#[AutoconfigureTag('app.agent_template_provider')]
interface AgentTemplateProvider
{
    /** @return list<AgentTemplate> */
    public function templates(): array;
}
