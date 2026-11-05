<?php

namespace App\Skill;

/** An instruction skill (a folder with a SKILL.md) contributed by a plugin. */
final readonly class Skill
{
    public function __construct(
        /** `<plugin>/<folder>`, the identifier agents are assigned and call. */
        public string $key,
        public string $name,
        public string $description,
        public string $plugin,
        /** Absolute path of the skill folder. */
        public string $path,
    ) {
    }
}
