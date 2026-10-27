<?php

namespace App\Tests\Runner;

use App\Entity\Agent;
use App\Entity\Company;
use App\Runner\RunContext;
use App\Runner\RunStatus;
use App\Runner\SymfonyAiRunner;
use PHPUnit\Framework\TestCase;
use Symfony\AI\Agent\Toolbox\Attribute\AsTool;
use Symfony\AI\Platform\Result\ToolCall;
use Symfony\AI\Platform\Result\ToolCallResult;
use Symfony\AI\Platform\Test\MockPlatformFactory;
use Symfony\Component\DependencyInjection\ServiceLocator;

final class SymfonyAiRunnerTest extends TestCase
{
    public function testRunsToolLoopOnConfiguredPlatform(): void
    {
        $calls = 0;
        $platform = MockPlatformFactory::createPlatform(static function () use (&$calls) {
            return 1 === ++$calls ? new ToolCallResult([new ToolCall('call-1', 'get_company', [])]) : 'All done.';
        });
        $tool = new #[AsTool('get_company', 'Reads the company')] class() {
            public function __invoke(): string
            {
                return '{"name":"Acme"}';
            }
        };
        $runner = new SymfonyAiRunner(new ServiceLocator(['mock' => static fn () => $platform]), [$tool]);
        $agent = (new Agent(new Company()))->setAdapter('symfony_ai')->setAdapterConfig(['platform' => 'mock', 'model' => 'any']);
        $events = [];

        $result = $runner->run(new RunContext($agent, 'You are X.', 'Go', static function (string $type, string $message) use (&$events) {
            $events[] = $type;
        }));

        self::assertSame(RunStatus::Succeeded, $result->status, (string) $result->error);
        self::assertSame('All done.', $result->output);
        self::assertSame(2, $calls, 'model called once for the tool call, once for the answer');
        self::assertContains('tool_call', $events);
    }

    public function testReportsMissingPlatformAsFailedRun(): void
    {
        $runner = new SymfonyAiRunner(new ServiceLocator([]));
        $agent = (new Agent(new Company()))->setAdapter('symfony_ai')->setAdapterConfig(['platform' => 'nope', 'model' => 'x']);

        $result = $runner->run(new RunContext($agent, '', 'Go'));

        self::assertSame(RunStatus::Failed, $result->status);
        self::assertStringContainsString('nope', (string) $result->error);
    }
}
