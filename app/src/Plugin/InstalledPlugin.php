<?php

namespace App\Plugin;

/** An enabled plugin together with the directory its files live in. */
final readonly class InstalledPlugin
{
    public function __construct(
        public PluginManifest $manifest,
        public string $path,
    ) {
    }
}
