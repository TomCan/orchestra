<?php

namespace App\Skill;

use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/** Reads a SKILL.md: YAML frontmatter (name, description) followed by markdown instructions. */
final class SkillParser
{
    /**
     * @return array{name: string, description: string, body: string}
     *
     * @throws \InvalidArgumentException when the file is not a usable skill
     */
    public function parse(string $markdown, string $fallbackName): array
    {
        if (!preg_match('/\A---\R(.*?)\R---\R?(.*)\z/s', $markdown, $m)) {
            throw new \InvalidArgumentException('SKILL.md must start with YAML frontmatter.');
        }
        try {
            $meta = Yaml::parse($m[1]);
        } catch (ParseException $e) {
            throw new \InvalidArgumentException('Invalid frontmatter: '.$e->getMessage(), 0, $e);
        }
        if (!is_array($meta)) {
            throw new \InvalidArgumentException('Frontmatter must be a mapping.');
        }
        $description = $meta['description'] ?? null;
        if (!is_string($description) || '' === trim($description)) {
            throw new \InvalidArgumentException('A skill needs a "description" so agents know when to use it.');
        }
        $name = $meta['name'] ?? $fallbackName;

        return [
            'name' => is_string($name) && '' !== trim($name) ? trim($name) : $fallbackName,
            'description' => trim($description),
            'body' => trim($m[2]),
        ];
    }
}
