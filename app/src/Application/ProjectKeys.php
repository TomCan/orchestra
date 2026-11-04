<?php

namespace App\Application;

use App\Repository\ProjectRepository;

/**
 * Suggests a unique project key (capital letters and digits) from a project name.
 */
final class ProjectKeys
{
    private const MAX_LENGTH = 10;

    public function __construct(private readonly ProjectRepository $projects)
    {
    }

    public function generate(string $name): string
    {
        $words = preg_split('/[^A-Za-z0-9]+/', self::ascii($name), -1, \PREG_SPLIT_NO_EMPTY) ?: [];
        $base = 1 === \count($words) ? substr($words[0], 0, 4) : implode('', array_map(static fn (string $w) => $w[0], \array_slice($words, 0, 5)));
        $base = strtoupper($base) ?: 'PROJ';

        $key = $base;
        for ($i = 2; $this->projects->findOneBy(['key' => $key]); ++$i) {
            $key = substr($base, 0, self::MAX_LENGTH - \strlen((string) $i)).$i;
        }

        return $key;
    }

    private static function ascii(string $text): string
    {
        return iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text) ?: $text;
    }
}
