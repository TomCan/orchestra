<?php

namespace App\Plugin;

use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/** Splits a markdown file into its YAML frontmatter and body. Shared by skills and agent templates. */
final class Frontmatter
{
    /**
     * @return array{0: array<string, mixed>, 1: string} metadata and the trimmed body
     *
     * @throws \InvalidArgumentException
     */
    public static function split(string $markdown): array
    {
        if (!preg_match('/\A---\R(.*?)\R---\R?(.*)\z/s', $markdown, $m)) {
            throw new \InvalidArgumentException('The file must start with YAML frontmatter.');
        }
        try {
            $meta = Yaml::parse($m[1]);
        } catch (ParseException $e) {
            throw new \InvalidArgumentException('Invalid frontmatter: '.$e->getMessage(), 0, $e);
        }
        if (!is_array($meta)) {
            throw new \InvalidArgumentException('Frontmatter must be a mapping.');
        }

        return [$meta, trim($m[2])];
    }
}
