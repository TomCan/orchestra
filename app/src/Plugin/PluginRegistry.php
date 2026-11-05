<?php

namespace App\Plugin;

use App\Repository\PluginRepository;

/** The enabled data plugins, with their manifests read from disk. Contribution registries build on this. */
final class PluginRegistry
{
    /** @var list<InstalledPlugin>|null */
    private ?array $enabled = null;

    public function __construct(
        private readonly PluginRepository $plugins,
        private readonly PluginInstaller $installer,
        private readonly ManifestParser $parser,
    ) {
    }

    /**
     * @return list<InstalledPlugin>
     */
    public function enabled(): array
    {
        if (null !== $this->enabled) {
            return $this->enabled;
        }
        $result = [];
        foreach ($this->plugins->findAllSorted() as $plugin) {
            if (!$plugin->isEnabled()) {
                continue;
            }
            $path = $this->installer->pathFor($plugin->getName());
            try {
                $result[] = new InstalledPlugin($this->parser->parseFile($path), $path);
            } catch (InvalidPluginException) {
                // Files missing or broken on disk: skip it rather than break every run.
            }
        }

        return $this->enabled = $result;
    }

    public function reset(): void
    {
        $this->enabled = null;
    }
}
