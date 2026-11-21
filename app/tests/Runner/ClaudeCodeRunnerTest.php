<?php

namespace App\Tests\Runner;

use App\Entity\Agent;
use App\Entity\Company;
use App\Entity\Connection;
use App\Entity\Project;
use App\Repository\ConnectionRepository;
use App\Runner\ClaudeCodeRunner;
use App\Runner\PermissionPolicy;
use App\Runner\RunContext;
use App\Runner\RunStatus;
use App\Security\RunTokenManager;
use PHPUnit\Framework\TestCase;

final class ClaudeCodeRunnerTest extends TestCase
{
    public function testWithoutAConnectionTheOwnLoginIsUsed(): void
    {
        $agent = (new Agent(new Company()))->setAdapter('claude_code')->setAdapterConfig(['connection' => '']);

        self::assertSame(['ANTHROPIC_API_KEY' => false, 'ANTHROPIC_AUTH_TOKEN' => false], $this->runnerWith(null)->environment(new RunContext($agent, '', '')));
    }

    public function testTheConnectionsVariablesArePassedToTheCli(): void
    {
        $_SERVER['ORCH_T_ACME_KEY'] = 'sk-acme';
        $connection = (new Connection(new Company()))->setName('Acme')->setHarness('claude_code')
            ->setVariables("# another login\nCLAUDE_CONFIG_DIR=/srv/claude-acme\nANTHROPIC_API_KEY=\${ORCH_T_ACME_KEY}\nLABEL=key \${ANTHROPIC_API_KEY}");
        $agent = (new Agent(new Company()))->setAdapter('claude_code')->setAdapterConfig(['connection' => '3']);

        $env = $this->runnerWith($connection)->environment(new RunContext($agent, '', ''));

        self::assertSame('/srv/claude-acme', $env['CLAUDE_CONFIG_DIR']);
        self::assertSame('sk-acme', $env['ANTHROPIC_API_KEY'], 'a connection may opt into an API key explicitly');
        self::assertSame('key sk-acme', $env['LABEL'], 'values can refer to earlier lines');
        self::assertFalse($env['ANTHROPIC_AUTH_TOKEN']);
    }

    public function testRefusesAConnectionOfAnotherHarness(): void
    {
        $connection = (new Connection(new Company()))->setName('HF')->setBaseUrl('https://router.huggingface.co/v1');
        $agent = (new Agent(new Company()))->setAdapter('claude_code')->setAdapterConfig(['connection' => '3']);

        $this->expectExceptionMessage('for another harness');
        $this->runnerWith($connection)->environment(new RunContext($agent, '', ''));
    }

    private function runnerWith(?Connection $connection): ClaudeCodeRunner
    {
        $repository = $this->createStub(ConnectionRepository::class);
        $repository->method('find')->willReturn($connection);

        return new ClaudeCodeRunner(new RunTokenManager('secret'), 'http://localhost:9000', sys_get_temp_dir(), new PermissionPolicy(\dirname(__DIR__, 2).'/config/permissions'), $this->createStub(\App\Skill\SkillMaterializer::class), new \App\Skill\ToolSkillRegistry([]), new \App\Inference\EnvResolver(), $repository);
    }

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
        $runner = new ClaudeCodeRunner($tokens, 'http://localhost:9000/', sys_get_temp_dir(), new PermissionPolicy(\dirname(__DIR__, 2).'/config/permissions'), $this->createStub(\App\Skill\SkillMaterializer::class), new \App\Skill\ToolSkillRegistry([]), new \App\Inference\EnvResolver(), $this->createStub(\App\Repository\ConnectionRepository::class));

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
        $runner = new ClaudeCodeRunner(new RunTokenManager('secret'), 'http://localhost:9000', sys_get_temp_dir(), new PermissionPolicy(\dirname(__DIR__, 2).'/config/permissions'), $this->createStub(\App\Skill\SkillMaterializer::class), new \App\Skill\ToolSkillRegistry([$provider]), new \App\Inference\EnvResolver(), $this->createStub(\App\Repository\ConnectionRepository::class));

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
            echo '{"type":"stream_event","parent_tool_use_id":null,"event":{"type":"message_start","message":{}}}'
            echo '{"type":"stream_event","parent_tool_use_id":null,"event":{"type":"content_block_start","index":0,"content_block":{"type":"text","text":""}}}'
            echo '{"type":"stream_event","parent_tool_use_id":null,"event":{"type":"content_block_delta","index":0,"delta":{"type":"text_delta","text":"All "}}}'
            echo '{"type":"stream_event","parent_tool_use_id":"toolu_1","event":{"type":"content_block_delta","index":0,"delta":{"type":"text_delta","text":"subagent"}}}'
            echo '{"type":"stream_event","parent_tool_use_id":null,"event":{"type":"content_block_delta","index":0,"delta":{"type":"text_delta","text":"done."}}}'
            echo '{"type":"assistant","message":{"content":[{"type":"text","text":"All done."}]}}'
            printf '%s' '{"total_cost_usd":0.5,"type":"result","is_error":false,"result":"All done.","session_id":"s-1","duration_ms":1200,"usage":{"input_tokens":3,"output_tokens":4}}'
            SH);
        chmod($bin.'/claude', 0o755);
        $path = getenv('PATH');
        putenv('PATH='.$bin.':'.$path);

        try {
            $agent = (new Agent(new Company()))->setAdapter('claude_code');
            (new \ReflectionProperty($agent, 'id'))->setValue($agent, 7);
            $runner = new ClaudeCodeRunner(new RunTokenManager('secret'), 'http://localhost:9000', sys_get_temp_dir(), new PermissionPolicy(\dirname(__DIR__, 2).'/config/permissions'), $this->createStub(\App\Skill\SkillMaterializer::class), new \App\Skill\ToolSkillRegistry([]), new \App\Inference\EnvResolver(), $this->createStub(\App\Repository\ConnectionRepository::class));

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
            // The reply as it is written; a subagent's text is not part of it.
            ['draft_reset', ''],
            ['delta', 'All '],
            ['delta', 'done.'],
            ['message', 'All done.'],
        ], $events);
        self::assertSame(RunStatus::Succeeded, $result->status, (string) $result->error);
        self::assertSame('All done.', $result->output);
        self::assertSame('s-1', $result->sessionId);
        self::assertSame(0.5, $result->costUsd);

        // The agent works in its own directory, named by its uuid, not by its (reusable) database id.
        $dir = sys_get_temp_dir().'/'.$agent->getUuid()->toRfc4122();
        self::assertDirectoryExists($dir);
        rmdir($dir);
        self::assertNotEquals($agent->getUuid(), (new Agent(new Company()))->getUuid());
    }

    /**
     * @return iterable<string, array{list<string>, RunStatus}>
     */
    public static function failedRuns(): iterable
    {
        $limit = static fn (string $window, string $text) => [
            '{"type":"rate_limit_event","rate_limit_info":{"status":"rejected","resetsAt":1794352200,"rateLimitType":"'.$window.'","unifiedWindows":{"'.$window.'":{"utilization":1,"resetsAt":1794352200,"status":"rejected"}}}}',
            '{"type":"result","is_error":true,"subtype":"success","api_error_status":429,"api_error":"usage_limit_reached","terminal_reason":"api_error","result":"'.$text.'","session_id":"s-1"}',
        ];

        // As captured from Claude Code 2.1.322 on a Pro subscription.
        yield '5-hour limit' => [$limit('five_hour', "You've hit your 5-hour limit · resets 12:10am (Europe/Brussels)"), RunStatus::Parked];
        yield 'weekly limit, other wording' => [$limit('seven_day', 'Weekly allowance used up · back on Thu'), RunStatus::Parked];
        yield 'rejected rate limit event only' => [[$limit('five_hour', 'x')[0], '{"type":"result","is_error":true,"result":"Stopped","session_id":"s-1"}'], RunStatus::Parked];
        yield 'limit wording alone' => [['{"type":"result","is_error":true,"result":"Could not finish: the API hit a rate limit and quota checks failed","session_id":"s-1"}'], RunStatus::Failed];
        yield 'other API error' => [['{"type":"result","is_error":true,"api_error_status":500,"api_error":"api_error","result":"Internal server error","session_id":"s-1"}'], RunStatus::Failed];
        yield 'allowed rate limit event' => [['{"type":"rate_limit_event","rate_limit_info":{"status":"allowed"}}', '{"type":"result","is_error":true,"result":"Tool crashed","session_id":"s-1"}'], RunStatus::Failed];
    }

    /**
     * @param list<string> $events
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('failedRuns')]
    public function testTellsUsageLimitsFromOtherFailures(array $events, RunStatus $expected): void
    {
        $result = $this->runFakeClaude($events, 1);

        self::assertSame($expected, $result->status);
        self::assertNull($result->output);
        self::assertNotEmpty($result->error);
    }

    public function testAParkedRunRetriesOnceEveryRejectedWindowHasReset(): void
    {
        $result = $this->runFakeClaude([
            '{"type":"rate_limit_event","rate_limit_info":{"status":"rejected","resetsAt":1794352200,"rateLimitType":"five_hour","unifiedWindows":{"five_hour":{"resetsAt":1794352200,"status":"rejected"},"seven_day":{"resetsAt":1794783600,"status":"rejected"},"opus":{"resetsAt":1794999999,"status":"allowed"}}}}',
            '{"type":"result","is_error":true,"api_error":"usage_limit_reached","result":"Limit","session_id":"s-1"}',
        ], 1);

        self::assertSame(RunStatus::Parked, $result->status);
        self::assertSame(1794783600, $result->retryAfter?->getTimestamp(), 'the weekly window resets last; an allowed window does not count');
        self::assertNull($this->runFakeClaude(['{"type":"result","is_error":true,"api_error":"usage_limit_reached","result":"Limit"}'], 1)->retryAfter);
    }

    /**
     * Runs the runner against a stand-in `claude` that prints the given stream-json events.
     *
     * @param list<string> $events
     */
    private function runFakeClaude(array $events, int $exitCode): \App\Runner\RunResult
    {
        $bin = sys_get_temp_dir().'/fake-claude-'.uniqid();
        mkdir($bin);
        file_put_contents($bin.'/events', implode("\n", $events)."\n");
        file_put_contents($bin.'/claude', "#!/bin/sh\ncat >/dev/null\ncat '$bin/events'\nexit $exitCode\n");
        chmod($bin.'/claude', 0o755);
        $path = getenv('PATH');
        putenv('PATH='.$bin.':'.$path);

        try {
            $agent = (new Agent(new Company()))->setAdapter('claude_code');
            (new \ReflectionProperty($agent, 'id'))->setValue($agent, 7);
            $runner = new ClaudeCodeRunner(new RunTokenManager('secret'), 'http://localhost:9000', sys_get_temp_dir(), new PermissionPolicy(\dirname(__DIR__, 2).'/config/permissions'), $this->createStub(\App\Skill\SkillMaterializer::class), new \App\Skill\ToolSkillRegistry([]), new \App\Inference\EnvResolver(), $this->createStub(\App\Repository\ConnectionRepository::class));

            return $runner->run(new RunContext($agent, 'sys', 'Do it'));
        } finally {
            putenv('PATH='.$path);
            array_map('unlink', [$bin.'/claude', $bin.'/events']);
            rmdir($bin);
        }
    }
}
