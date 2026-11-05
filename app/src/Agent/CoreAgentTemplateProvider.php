<?php

namespace App\Agent;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** The templates that ship with Orchestra, in `resources/agent_templates`. */
final class CoreAgentTemplateProvider implements AgentTemplateProvider
{
    public function __construct(
        #[Autowire('%kernel.project_dir%/resources/agent_templates')]
        private readonly string $dir,
        private readonly AgentTemplateParser $parser,
    ) {
    }

    public function templates(): array
    {
        return $this->parser->parseDirectory($this->dir);
    }
}
