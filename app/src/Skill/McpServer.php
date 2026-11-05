<?php

namespace App\Skill;

use App\Inference\EnvResolver;

/**
 * How to reach an external MCP server: a local process (`command`) or a remote endpoint (`url`).
 * Text values may use `${VAR}`; `${PLUGIN_DIR}` is the folder of the plugin that declares the server.
 */
final readonly class McpServer
{
    /**
     * @param list<string>          $args
     * @param array<string, string> $env     extra environment for a local process
     * @param array<string, string> $headers request headers for a remote server
     */
    public function __construct(
        public string $pluginDir,
        public ?string $command = null,
        public array $args = [],
        public array $env = [],
        public ?string $url = null,
        public array $headers = [],
    ) {
    }

    /**
     * Same server with every `${VAR}` replaced.
     *
     * @throws \RuntimeException when a variable is not defined
     */
    public function resolve(EnvResolver $resolver): self
    {
        $vars = ['PLUGIN_DIR' => $this->pluginDir];
        $r = static fn (string $v): string => $resolver->resolve($v, $vars);

        return new self(
            $this->pluginDir,
            null === $this->command ? null : $r($this->command),
            array_map($r, $this->args),
            array_map($r, $this->env),
            null === $this->url ? null : $r($this->url),
            array_map($r, $this->headers),
        );
    }
}
