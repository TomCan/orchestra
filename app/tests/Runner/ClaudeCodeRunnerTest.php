<?php

namespace App\Tests\Runner;

use App\Entity\Agent;
use App\Entity\Company;
use App\Runner\ClaudeCodeRunner;
use App\Runner\RunContext;
use App\Security\RunTokenManager;
use PHPUnit\Framework\TestCase;

final class ClaudeCodeRunnerTest extends TestCase
{
    public function testBuildsCommandFromAgentConfig(): void
    {
        $agent = (new Agent(new Company()))->setAdapter('claude_code')->setAdapterConfig([
            'model' => 'sonnet',
            'permissionMode' => 'plan',
            'maxBudgetUsd' => 2,
        ]);
        (new \ReflectionProperty($agent, 'id'))->setValue($agent, 7);
        $tokens = new RunTokenManager('secret');
        $runner = new ClaudeCodeRunner($tokens, 'http://localhost:9000/', sys_get_temp_dir());

        $command = $runner->buildCommand(new RunContext($agent, 'You are X.', 'Do it'));

        self::assertSame(['claude', '-p'], \array_slice($command, 0, 2));
        self::assertSame('You are X.', $command[array_search('--append-system-prompt', $command, true) + 1]);
        self::assertSame('plan', $command[array_search('--permission-mode', $command, true) + 1]);
        self::assertSame('sonnet', $command[array_search('--model', $command, true) + 1]);
        self::assertSame('2', $command[array_search('--max-budget-usd', $command, true) + 1]);
        self::assertContains('--strict-mcp-config', $command);
        self::assertNotContains('Do it', $command, 'the prompt goes through stdin, not argv');

        $mcp = json_decode($command[array_search('--mcp-config', $command, true) + 1], true);
        $server = $mcp['mcpServers']['orchestra'];
        self::assertSame('http://localhost:9000/mcp', $server['url']);
        self::assertSame(7, $tokens->verify(substr($server['headers']['Authorization'], \strlen('Bearer '))));
    }
}
