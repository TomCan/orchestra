<?php

namespace App\Agent;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class AgentTemplates
{
    public function __construct(
        #[Autowire('%kernel.project_dir%/resources/agent_templates')]
        private readonly string $dir,
    ) {
    }

    /**
     * @return array<string, AgentTemplate>
     */
    public function all(): array
    {
        $consultant = new AgentTemplate(
            key: 'business-consultant',
            label: 'Business consultant',
            name: 'Consultant',
            title: 'Business consultant',
            responsibilities: 'Helps the owner define the company: mission, values, goals and targets, and proposes the roles (agents) needed to reach them.',
            instructions: (string) file_get_contents($this->dir.'/business-consultant.md'),
        );

        return [$consultant->key => $consultant];
    }

    public function get(string $key): ?AgentTemplate
    {
        return $this->all()[$key] ?? null;
    }
}
