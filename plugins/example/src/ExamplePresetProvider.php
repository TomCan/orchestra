<?php

namespace Orchestra\ExamplePlugin;

use App\Inference\Preset;
use App\Inference\PresetProvider;

final class ExamplePresetProvider implements PresetProvider
{
    public function presets(): array
    {
        return [new Preset('example-vllm', 'vLLM (local, example plugin)', 'http://localhost:8000/v1')];
    }
}
