<?php

namespace App\Plugin;

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

/**
 * Base class for the bundle of a code plugin. Every class in the folder of the bundle class (and below) becomes an
 * autowired, autoconfigured service, so implementing an extension port is enough to contribute:
 *
 *   - App\Runner\AgentRunner          a harness
 *   - App\Inference\PlatformType      a kind of inference service
 *   - App\Inference\PresetProvider    connection presets
 *   - App\Agent\AgentTemplateProvider agent templates
 *   - App\Skill\ToolSkillProvider     tool skills
 *
 * Enable a plugin by adding its bundle class to config/bundles.php.
 */
abstract class AbstractCodePlugin extends AbstractBundle implements CodePlugin
{
    public function description(): string
    {
        return '';
    }

    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $reflection = new \ReflectionClass($this);
        $dir = \dirname((string) $reflection->getFileName());

        $container->services()
            ->defaults()->autowire()->autoconfigure()
            ->load($reflection->getNamespaceName().'\\', $dir.'/')
            ->exclude($dir.'/'.basename((string) $reflection->getFileName()))
        ;
    }
}
