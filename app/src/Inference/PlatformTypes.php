<?php

namespace App\Inference;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

final class PlatformTypes
{
    /** @var array<string, PlatformType> */
    private array $types = [];

    /**
     * @param iterable<PlatformType> $types
     */
    public function __construct(#[AutowireIterator('app.platform_type')] iterable $types)
    {
        foreach ($types as $type) {
            $this->types[$type::key()] = $type;
        }
    }

    public function get(string $key): PlatformType
    {
        return $this->types[$key] ?? throw new \RuntimeException(sprintf('Unknown connection type "%s" (is its plugin installed?), expected one of: %s', $key, implode(', ', array_keys($this->types))));
    }

    /**
     * @return array<string, PlatformType>
     */
    public function all(): array
    {
        return $this->types;
    }
}
