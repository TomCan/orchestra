<?php

namespace App\Agent;

use App\Plugin\PluginRegistry;

/** Templates in `agent_templates/` of enabled plugins, keyed `<plugin>/<file>`. */
final class PluginAgentTemplateProvider implements AgentTemplateProvider
{
    public function __construct(
        private readonly PluginRegistry $plugins,
        private readonly AgentTemplateParser $parser,
    ) {
    }

    public function templates(): array
    {
        $templates = [];
        foreach ($this->plugins->enabled() as $plugin) {
            array_push($templates, ...$this->parser->parseDirectory($plugin->path.'/agent_templates', $plugin->manifest->name.'/'));
        }

        return $templates;
    }
}
