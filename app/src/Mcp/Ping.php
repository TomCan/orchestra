<?php

namespace App\Mcp;

use Mcp\Capability\Attribute\McpTool;

final class Ping
{
    #[McpTool(name: 'ping', description: 'Connectivity check for harnesses.')]
    public function ping(): string
    {
        return 'pong';
    }
}
