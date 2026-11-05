<?php

namespace App\Tests\Skill;

use App\Ai\Tool\ToolErrors;
use App\Entity\Agent;
use App\Entity\Company;
use App\Inference\EnvResolver;
use App\Skill\McpServer;
use App\Skill\McpServerToolbox;
use App\Skill\ToolboxFactory;
use App\Skill\ToolSkill;
use App\Skill\ToolSkillProvider;
use App\Skill\ToolSkillRegistry;
use PHPUnit\Framework\TestCase;
use Symfony\AI\Agent\Toolbox\Exception\ToolNotFoundException;
use Symfony\AI\Platform\Result\ToolCall;

final class McpServerToolboxTest extends TestCase
{
    private function skill(array $env = [], ?string $command = null, ?array $args = null): ToolSkill
    {
        $dir = \dirname(__DIR__).'/fixtures';

        return new ToolSkill('demo/echo', 'echo', 'Test server', 'demo', new McpServer($dir, $command ?? PHP_BINARY, $args ?? ['${PLUGIN_DIR}/mcp_test_server.php'], $env));
    }

    public function testListsAndCallsToolsWithPrefixedNames(): void
    {
        $toolbox = new McpServerToolbox($this->skill(), new EnvResolver());
        try {
            $names = array_map(static fn ($t) => $t->getName(), $toolbox->getTools());
            self::assertContains('skill-demo-echo__shout', $names);
            self::assertNull($toolbox->error());

            $result = $toolbox->execute(new ToolCall('1', 'skill-demo-echo__shout', ['text' => 'hello']));
            self::assertSame('HELLO', $result->getResult());
        } finally {
            $toolbox->close();
        }
    }

    public function testToolErrorsReachTheModelAndUnknownToolsAreRefused(): void
    {
        $toolbox = new McpServerToolbox($this->skill(), new EnvResolver());
        try {
            try {
                $toolbox->execute(new ToolCall('1', 'skill-demo-echo__fail', []));
                self::fail('Expected a tool error');
            } catch (ToolErrors $e) {
                self::assertSame('Error: boom', $e->getToolCallResult());
            }
            $this->expectException(ToolNotFoundException::class);
            $toolbox->execute(new ToolCall('2', 'skill-demo-echo__missing', []));
        } finally {
            $toolbox->close();
        }
    }

    public function testServerGetsDeclaredEnvButNotTheAppsSecrets(): void
    {
        putenv('ORCHESTRA_TEST_SECRET=leak');
        putenv('ORCHESTRA_TEST_TOKEN=from-env');
        $toolbox = new McpServerToolbox($this->skill(['DECLARED' => '${ORCHESTRA_TEST_TOKEN}']), new EnvResolver());
        try {
            $call = static fn (string $n) => new ToolCall('1', 'skill-demo-echo__env', ['name' => $n]);
            self::assertSame('from-env', $toolbox->execute($call('DECLARED'))->getResult());
            self::assertSame('', $toolbox->execute($call('ORCHESTRA_TEST_SECRET'))->getResult());
        } finally {
            $toolbox->close();
            putenv('ORCHESTRA_TEST_SECRET');
            putenv('ORCHESTRA_TEST_TOKEN');
        }
    }

    public function testUnreachableServerOffersNoToolsAndExplainsWhy(): void
    {
        $toolbox = new McpServerToolbox($this->skill(command: '/nonexistent/binary', args: []), new EnvResolver());

        self::assertSame([], $toolbox->getTools());
        self::assertStringContainsString('demo/echo is unavailable', (string) $toolbox->error());
    }

    public function testAgentToolboxCombinesCoreAndSkillToolsAndReportsBrokenServersOnce(): void
    {
        $provider = new class([$this->skill(), new ToolSkill('demo/broken', 'broken', 'x', 'demo', new McpServer('/tmp', '/nonexistent/binary'))]) implements ToolSkillProvider {
            public function __construct(private array $skills)
            {
            }

            public function toolSkills(): array
            {
                return $this->skills;
            }
        };
        $factory = new ToolboxFactory([], new ToolSkillRegistry([$provider]), new EnvResolver());
        $agent = (new Agent(new Company()))->setToolSkills(['demo/echo', 'demo/broken', 'demo/uninstalled']);

        $warnings = [];
        $toolbox = $factory->forAgent($agent, static function (string $w) use (&$warnings): void {
            $warnings[] = $w;
        });
        try {
            $names = array_map(static fn ($t) => $t->getName(), $toolbox->getTools());
            $toolbox->getTools();
            self::assertContains('skill-demo-echo__shout', $names);
            self::assertCount(1, $warnings);
            self::assertStringContainsString('demo/broken', $warnings[0]);
            self::assertSame('HI', $toolbox->execute(new ToolCall('1', 'skill-demo-echo__shout', ['text' => 'hi']))->getResult());
        } finally {
            $toolbox->close();
        }
    }
}
