<?php

namespace App\Skill;

use Symfony\AI\Agent\Toolbox\ChainToolbox;
use Symfony\AI\Agent\Toolbox\ToolboxInterface;
use Symfony\AI\Agent\Toolbox\ToolResult;
use Symfony\AI\Platform\Result\ToolCall;

/** What one agent may call during one run: Orchestra's own tools plus its tool skills. Close it when the run ends. */
final class AgentToolbox implements ToolboxInterface
{
    private readonly ChainToolbox $chain;
    /** @var array<string, true> */
    private array $reported = [];

    /**
     * @param list<McpServerToolbox>           $servers
     * @param (\Closure(string): void)|null    $onWarning told once per unavailable tool skill
     */
    public function __construct(
        ToolboxInterface $core,
        private readonly array $servers,
        private readonly ?\Closure $onWarning = null,
    ) {
        $this->chain = new ChainToolbox([$core, ...$servers]);
    }

    public function getTools(): array
    {
        $tools = $this->chain->getTools();
        foreach ($this->servers as $server) {
            if (null !== $server->error() && !isset($this->reported[$server->skill()->key])) {
                $this->reported[$server->skill()->key] = true;
                ($this->onWarning)?->__invoke($server->error());
            }
        }

        return $tools;
    }

    public function execute(ToolCall $toolCall): ToolResult
    {
        return $this->chain->execute($toolCall);
    }

    public function close(): void
    {
        foreach ($this->servers as $server) {
            $server->close();
        }
    }
}
