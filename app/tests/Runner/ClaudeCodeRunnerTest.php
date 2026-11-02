<?php

namespace App\Tests\Runner;

use App\Entity\Agent;
use App\Entity\Company;
use App\Entity\Project;
use App\Runner\ClaudeCodeRunner;
use App\Runner\PermissionPolicy;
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
            'permissionProfile' => 'reviewer',
            'maxBudgetUsd' => 2,
        ]);
        (new \ReflectionProperty($agent, 'id'))->setValue($agent, 7);
        $tokens = new RunTokenManager('secret');
        $runner = new ClaudeCodeRunner($tokens, 'http://localhost:9000/', sys_get_temp_dir(), new PermissionPolicy(\dirname(__DIR__, 2).'/config/permissions'));

        $command = $runner->buildCommand(new RunContext($agent, 'You are X.', 'Do it'));

        self::assertSame(['claude', '-p'], \array_slice($command, 0, 2));
        self::assertSame('You are X.', $command[array_search('--append-system-prompt', $command, true) + 1]);
        self::assertSame('plan', $command[array_search('--permission-mode', $command, true) + 1]);
        self::assertSame('sonnet', $command[array_search('--model', $command, true) + 1]);
        self::assertSame('2', $command[array_search('--max-budget-usd', $command, true) + 1]);
        self::assertContains('--strict-mcp-config', $command);
        self::assertNotContains('Do it', $command, 'the prompt goes through stdin, not argv');

        $settings = json_decode($command[array_search('--settings', $command, true) + 1], true)['permissions'];
        self::assertContains('mcp__orchestra', $settings['allow']);
        self::assertContains('Read', $settings['allow']);
        self::assertContains('Edit', $settings['deny']);
        self::assertContains('Bash(sudo:*)', $settings['deny'], 'base rules apply to every profile');

        $mcp = json_decode($command[array_search('--mcp-config', $command, true) + 1], true);
        $server = $mcp['mcpServers']['orchestra'];
        self::assertSame('http://localhost:9000/mcp', $server['url']);
        self::assertSame(7, $tokens->verify(substr($server['headers']['Authorization'], \strlen('Bearer '))));
    }

    public function testProjectOverridesAreMergedIntoThePolicy(): void
    {
        $dir = sys_get_temp_dir().'/perm-'.uniqid();
        mkdir($dir.'/roles', 0777, true);
        file_put_contents($dir.'/roles/dev.json', '{"allow":["Read"],"deny":["Bash"]}');
        $project = (new Project(new Company()))->setPermissions('{"allow":["Bash(make:*)"],"additionalDirectories":["/srv/shared"]}');

        $policy = new PermissionPolicy($dir);

        self::assertSame(['Read'], $policy->settings('dev')['permissions']['allow']);
        $merged = $policy->settings('dev', $project)['permissions'];
        self::assertSame(['Read', 'Bash(make:*)'], $merged['allow']);
        self::assertSame(['Bash'], $merged['deny']);
        self::assertSame(['/srv/shared'], $merged['additionalDirectories']);
    }

    public function testValidatesProjectOverrides(): void
    {
        self::assertNull(PermissionPolicy::validateOverrides(null));
        self::assertNull(PermissionPolicy::validateOverrides('{"deny":["Bash"]}'));
        self::assertStringContainsString('Not valid JSON', PermissionPolicy::validateOverrides('{oops'));
        self::assertStringContainsString('not a valid rule', PermissionPolicy::validateOverrides('{"allow":["Bash:(composer:*)"]}'));
        self::assertNull(PermissionPolicy::validateOverrides('{"allow":["Bash(composer:*)","mcp__orchestra","Read"]}'));
        self::assertStringContainsString('Unknown key', PermissionPolicy::validateOverrides('{"allowed":[]}'));
        self::assertStringContainsString('list of non-empty strings', PermissionPolicy::validateOverrides('{"allow":"Read"}'));
    }
}
