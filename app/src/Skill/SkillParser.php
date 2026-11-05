<?php

namespace App\Skill;

use App\Plugin\Frontmatter;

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
        [$meta, $body] = Frontmatter::split($markdown);
        $description = $meta['description'] ?? null;
        if (!is_string($description) || '' === trim($description)) {
            throw new \InvalidArgumentException('A skill needs a "description" so agents know when to use it.');
        }
        $name = $meta['name'] ?? $fallbackName;

        return [
            'name' => is_string($name) && '' !== trim($name) ? trim($name) : $fallbackName,
            'description' => trim($description),
            'body' => $body,
        ];
    }
}
