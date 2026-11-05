<?php

namespace Orchestra\ExamplePlugin;

use App\Plugin\AbstractCodePlugin;

/** Everything else in this folder is registered automatically; see AbstractCodePlugin. */
final class ExamplePlugin extends AbstractCodePlugin
{
    public function description(): string
    {
        return 'Example plugin: an "echo" harness for trying out the orchestration without a model, and a local vLLM connection preset.';
    }
}
