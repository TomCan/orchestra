<?php

namespace App\Plugin;

use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

final class ManifestParser
{
    public function parseFile(string $pluginDir): PluginManifest
    {
        $file = rtrim($pluginDir, '/').'/'.PluginManifest::FILE;
        if (!is_file($file)) {
            throw new InvalidPluginException(sprintf('Missing %s.', PluginManifest::FILE));
        }

        return $this->parse((string) file_get_contents($file));
    }

    public function parse(string $yaml): PluginManifest
    {
        try {
            $data = Yaml::parse($yaml);
        } catch (ParseException $e) {
            throw new InvalidPluginException('Invalid YAML in '.PluginManifest::FILE.': '.$e->getMessage(), 0, $e);
        }
        if (!is_array($data)) {
            throw new InvalidPluginException(PluginManifest::FILE.' must be a YAML mapping.');
        }

        $name = $data['name'] ?? null;
        if (!is_string($name) || !preg_match('/^[a-z0-9][a-z0-9-]{0,63}$/', $name)) {
            throw new InvalidPluginException('"name" is required: lowercase letters, digits and dashes, max 64 characters.');
        }
        $version = $data['version'] ?? null;
        if (!is_string($version) || '' === $version) {
            throw new InvalidPluginException('"version" is required and must be a quoted string, e.g. version: "1.0".');
        }
        $permissions = $data['permissions'] ?? [];
        if (!is_array($permissions) || array_filter($permissions, static fn ($p) => !is_string($p))) {
            throw new InvalidPluginException('"permissions" must be a list of strings.');
        }
        foreach (['description', 'author'] as $optional) {
            if (isset($data[$optional]) && !is_string($data[$optional])) {
                throw new InvalidPluginException(sprintf('"%s" must be a string.', $optional));
            }
        }

        return new PluginManifest(
            name: $name,
            version: $version,
            description: $data['description'] ?? '',
            author: $data['author'] ?? null,
            permissions: array_values($permissions),
        );
    }
}
