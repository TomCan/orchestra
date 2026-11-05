<?php

namespace App\Inference;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/** All connection presets from every provider; the "other endpoint" preset always comes last. */
final class PresetRegistry
{
    /**
     * @param iterable<PresetProvider> $providers
     */
    public function __construct(
        #[AutowireIterator('app.preset_provider')]
        private readonly iterable $providers,
    ) {
    }

    /**
     * @return array<string, Preset>
     */
    public function all(): array
    {
        $all = [];
        foreach ($this->providers as $provider) {
            foreach ($provider->presets() as $preset) {
                $all[$preset->key] ??= $preset;
            }
        }
        if (isset($all[CorePresetProvider::CUSTOM])) {
            $custom = $all[CorePresetProvider::CUSTOM];
            unset($all[CorePresetProvider::CUSTOM]);
            $all[CorePresetProvider::CUSTOM] = $custom;
        }

        return $all;
    }

    public function get(?string $key): ?Preset
    {
        return $this->all()[(string) $key] ?? null;
    }
}
