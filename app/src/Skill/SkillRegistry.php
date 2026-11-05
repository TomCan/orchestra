<?php

namespace App\Skill;

use App\Plugin\PluginRegistry;

/** All instruction skills of the enabled plugins. Broken skills are skipped rather than breaking every run. */
final class SkillRegistry
{
    private const FILE = 'SKILL.md';
    private const MAX_FILE_BYTES = 200_000;

    public function __construct(
        private readonly PluginRegistry $plugins,
        private readonly SkillParser $parser,
    ) {
    }

    /**
     * @return array<string, Skill> indexed by key
     */
    public function all(): array
    {
        $skills = [];
        foreach ($this->plugins->enabled() as $plugin) {
            foreach (glob($plugin->path.'/skills/*', GLOB_ONLYDIR) ?: [] as $dir) {
                $folder = basename($dir);
                $file = $dir.'/'.self::FILE;
                if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/', $folder) || !is_file($file) || is_link($file)) {
                    continue;
                }
                try {
                    $meta = $this->parser->parse((string) file_get_contents($file), $folder);
                } catch (\InvalidArgumentException) {
                    continue;
                }
                $key = $plugin->manifest->name.'/'.$folder;
                $skills[$key] = new Skill($key, $meta['name'], $meta['description'], $plugin->manifest->name, $dir);
            }
        }

        return $skills;
    }

    public function get(string $key): ?Skill
    {
        return $this->all()[$key] ?? null;
    }

    /** The instructions of a skill, without the frontmatter. */
    public function body(Skill $skill): string
    {
        return $this->parser->parse((string) file_get_contents($skill->path.'/'.self::FILE), $skill->name)['body'];
    }

    /**
     * Other files shipped with the skill (scripts, references), relative to the skill folder.
     *
     * @return list<string>
     */
    public function files(Skill $skill): array
    {
        $files = [];
        $root = realpath($skill->path);
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($skill->path, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->isFile() && !$file->isLink() && self::FILE !== substr($file->getPathname(), strlen($root) + 1)) {
                $files[] = substr($file->getPathname(), strlen($skill->path) + 1);
            }
        }
        sort($files);

        return $files;
    }

    /**
     * @throws \InvalidArgumentException when the path leaves the skill folder, is missing or too large
     */
    public function read(Skill $skill, string $relativePath): string
    {
        $root = realpath($skill->path);
        $full = false;
        if ('' !== $relativePath && !str_contains($relativePath, "\0") && !str_starts_with($relativePath, '/')) {
            $full = realpath($skill->path.'/'.$relativePath);
        }
        if (false === $root || false === $full || !str_starts_with($full, $root.'/') || !is_file($full)) {
            throw new \InvalidArgumentException(sprintf('No file "%s" in skill %s.', $relativePath, $skill->key));
        }
        if (filesize($full) > self::MAX_FILE_BYTES) {
            throw new \InvalidArgumentException(sprintf('"%s" is too large to read.', $relativePath));
        }

        return (string) file_get_contents($full);
    }
}
