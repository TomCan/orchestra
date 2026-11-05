<?php

namespace App\Skill;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

final class ToolSkillRegistry
{
    /**
     * @param iterable<ToolSkillProvider> $providers
     */
    public function __construct(
        #[AutowireIterator('app.tool_skill_provider')]
        private readonly iterable $providers,
    ) {
    }

    /**
     * @return array<string, ToolSkill> indexed by key
     */
    public function all(): array
    {
        $all = [];
        foreach ($this->providers as $provider) {
            foreach ($provider->toolSkills() as $skill) {
                $all[$skill->key] ??= $skill;
            }
        }

        return $all;
    }

    /**
     * The installed skills among the given keys, in the order given.
     *
     * @param list<string> $keys
     *
     * @return list<ToolSkill>
     */
    public function resolve(array $keys): array
    {
        $all = $this->all();

        return array_values(array_filter(array_map(static fn (string $k) => $all[$k] ?? null, $keys)));
    }
}
