<?php

namespace App\Agent;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/** All agent templates from every provider (the app, plugins). */
final class AgentTemplates
{
    /**
     * @param iterable<AgentTemplateProvider> $providers
     */
    public function __construct(
        #[AutowireIterator('app.agent_template_provider')]
        private readonly iterable $providers,
    ) {
    }

    /**
     * @return array<string, AgentTemplate>
     */
    public function all(): array
    {
        $all = [];
        foreach ($this->providers as $provider) {
            foreach ($provider->templates() as $template) {
                $all[$template->key] ??= $template;
            }
        }

        return $all;
    }

    public function get(string $key): ?AgentTemplate
    {
        return $this->all()[$key] ?? null;
    }
}
