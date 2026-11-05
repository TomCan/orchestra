<?php

namespace App\Inference;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/** Extension port: contributes connection presets. Implemented by the app itself and by plugins. */
#[AutoconfigureTag('app.preset_provider')]
interface PresetProvider
{
    /** @return list<Preset> */
    public function presets(): array;
}
