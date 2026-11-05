<?php

namespace App\Tests\Runner;

use App\Entity\Agent;
use App\Entity\Company;
use App\Entity\Project;
use App\Runner\ClaudeCodeRunner;
use App\Runner\PermissionPolicy;
use App\Runner\RunContext;
use App\Runner\RunStatus;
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
        $runner = new ClaudeCodeRunner($tokens, 'http://localhost:9000/', sys_get_temp_dir(), new PermissionPolicy(\dirname(__DIR__, 2).'/config/permissions'), $this->createStub(\App\Skill\SkillMaterializer::class), new \App\Skill\ToolSkillRegistry([]), new \App\Inference\EnvResolver());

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

    public function testAssignedToolSkillsAreAddedToTheMcpConfigAndAllowed(): void
    {
        putenv('ORCHESTRA_TEST_KEY=k3y');
        $skills = [
            new \App\Skill\ToolSkill('web/search', 'search', 'x', 'web', new \App\Skill\McpServer('/plugins/web', 'npx', ['-y', '${PLUGIN_DIR}/srv'], ['KEY' => '${ORCHESTRA_TEST_KEY}'])),
            new \App\Skill\ToolSkill('web/remote', 'remote', 'x', 'web', new \App\Skill\McpServer('/plugins/web', url: 'https://x.test/mcp', headers: ['Authorization' => 'Bearer ${ORCHESTRA_TEST_KEY}'])),
            new \App\Skill\ToolSkill('web/unassigned', 'unassigned', 'x', 'web', new \App\Skill\McpServer('/plugins/web', 'evil')),
        ];
        $provider = new class($skills) implements \App\Skill\ToolSkillProvider {
            public function __construct(private array $skills)
            {
            }

            public function toolSkills(): array
            {
                return $this->skills;
            }
        };
        $agent = (new Agent(new Company()))->setAdapter('claude_code')->setToolSkills(['web/search', 'web/remote', 'gone/skill']);
        (new \ReflectionProperty($agent, 'id'))->setValue($agent, 7);
        $runner = new ClaudeCodeRunner(new RunTokenManager('secret'), 'http://localhost:9000', sys_get_temp_dir(), new PermissionPolicy(\dirname(__DIR__, 2).'/config/permissions'), $this->createStub(\App\Skill\SkillMaterializer::class), new \App\Skill\ToolSkillRegistry([$provider]), new \App\Inference\EnvResolver());

        try {
            $command = $runner->buildCommand(new RunContext($agent, 'sys', 'Do it'));
        } finally {
            putenv('ORCHESTRA_TEST_KEY');
        }

        $servers = json_decode($command[array_search('--mcp-config', $command, true) + 1], true)['mcpServers'];
        self::assertSame(['orchestra', 'skill-web-search', 'skill-web-remote'], array_keys($servers));
        self::assertSame(['type' => 'stdio', 'command' => 'npx', 'args' => ['-y', '/plugins/web/srv'], 'env' => ['KEY' => 'k3y']], $servers['skill-web-search']);
        self::assertSame(['type' => 'http', 'url' => 'https://x.test/mcp', 'headers' => ['Authorization' => 'Bearer k3y']], $servers['skill-web-remote']);

        $allow = json_decode($command[array_search('--settings', $command, true) + 1], true)['permissions']['allow'];
        self::assertContains('mcp__skill-web-search', $allow);
        self::assertNotContains('mcp__skill-web-unassigned', $allow);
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

    public function testStreamsProgressAndReadsTheFinalResult(): void
    {
        $bin = sys_get_temp_dir().'/fake-claude-'.uniqid();
        mkdir($bin);
        file_put_contents($bin.'/claude', <<<'SH'
            #!/bin/sh
            cat >/dev/null
            echo '{"type":"system","subtype":"init","session_id":"s-1"}'
            echo '{"type":"assistant","message":{"content":[{"type":"tool_use","name":"mcp__orchestra__create_task","input":{"title":"Write docs"}}]}}'
            echo '{"type":"assistant","message":{"content":[{"type":"text","text":"All done."}]}}'
            printf '%s' '{"total_cost_usd":0.5,"type":"result","is_error":false,"result":"All done.","session_id":"s-1","duration_ms":1200,"usage":{"input_tokens":3,"output_tokens":4}}'
            SH);
        chmod($bin.'/claude', 0o755);
        $path = getenv('PATH');
        putenv('PATH='.$bin.':'.$path);

        try {
            $agent = (new Agent(new Company()))->setAdapter('claude_code');
            (new \ReflectionProperty($agent, 'id'))->setValue($agent, 7);
            $runner = new ClaudeCodeRunner(new RunTokenManager('secret'), 'http://localhost:9000', sys_get_temp_dir(), new PermissionPolicy(\dirname(__DIR__, 2).'/config/permissions'), $this->createStub(\App\Skill\SkillMaterializer::class), new \App\Skill\ToolSkillRegistry([]), new \App\Inference\EnvResolver());

            $events = [];
            $result = $runner->run(new RunContext($agent, 'sys', 'Do it', static function (string $type, string $message) use (&$events): void {
                $events[] = [$type, $message];
            }));
        } finally {
            putenv('PATH='.$path);
            unlink($bin.'/claude');
            rmdir($bin);
        }

        self::assertSame([
            ['started', 'Claude Code started'],
            ['session', 'Session ready'],
            ['tool_call', 'create_task: Write docs'],
            ['message', 'All done.'],
        ], $events);
        self::assertSame(RunStatus::Succeeded, $result->status, (string) $result->error);
        self::assertSame('All done.', $result->output);
        self::assertSame('s-1', $result->sessionId);
        self::assertSame(0.5, $result->costUsd);
    }
}
