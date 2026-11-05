<?php

namespace App\Tests\Plugin;

use App\Inference\PresetRegistry;
use App\Kernel;
use App\Runner\RunnerRegistry;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/** Boots the real kernel with the example plugin's bundle added, as config/bundles.php would. */
final class CodePluginTest extends KernelTestCase
{
    protected static function getKernelClass(): string
    {
        $src = \dirname(__DIR__, 3).'/plugins/example/src';
        foreach (glob($src.'/*.php') as $file) {
            require_once $file;
        }

        return KernelWithExamplePlugin::class;
    }

    public function testTheExamplePluginContributesToTheExtensionPorts(): void
    {
        self::bootKernel();
        $c = static::getContainer();

        $runners = $c->get(RunnerRegistry::class)->all();
        self::assertArrayHasKey('example_echo', $runners);
        self::assertArrayHasKey('claude_code', $runners, 'core harnesses are still there');
        self::assertArrayHasKey('example-vllm', $c->get(PresetRegistry::class)->all());
        self::assertArrayHasKey('openai', $c->get(PresetRegistry::class)->all());

        $plugins = array_filter(self::$kernel->getBundles(), static fn ($b) => $b instanceof \App\Plugin\CodePlugin);
        self::assertSame(['ExamplePlugin'], array_keys($plugins));
    }
}

final class KernelWithExamplePlugin extends Kernel
{
    public function registerBundles(): iterable
    {
        yield from parent::registerBundles();
        yield new \Orchestra\ExamplePlugin\ExamplePlugin();
    }

    public function getCacheDir(): string
    {
        return $this->getProjectDir().'/var/cache/'.$this->environment.'_example_plugin';
    }
}
