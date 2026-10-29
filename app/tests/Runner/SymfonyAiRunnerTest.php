<?php

namespace App\Tests\Runner;

use App\Ai\Tool\ToolErrors;
use App\Entity\Agent;
use App\Entity\Company;
use App\Runner\RunContext;
use App\Runner\RunStatus;
use App\Repository\AgentRepository;
use App\Runner\SymfonyAiRunner;
use App\Security\CurrentAgent;
use PHPUnit\Framework\TestCase;
use Symfony\AI\Agent\Toolbox\Attribute\AsTool;
use Symfony\AI\Platform\Result\ToolCall;
use Symfony\AI\Platform\Result\ToolCallResult;
use Symfony\AI\Platform\Test\MockPlatformFactory;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;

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
        $runner = new SymfonyAiRunner(new ServiceLocator(['mock' => static fn () => $platform]), [$tool], $this->currentAgent());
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
        $runner = new SymfonyAiRunner(new ServiceLocator([]), [], $this->currentAgent());
        $agent = (new Agent(new Company()))->setAdapter('symfony_ai')->setAdapterConfig(['platform' => 'nope', 'model' => 'x']);

        $result = $runner->run(new RunContext($agent, '', 'Go'));

        self::assertSame(RunStatus::Failed, $result->status);
        self::assertStringContainsString('nope', (string) $result->error);
    }

    public function testToolsRunAsTheCallingAgent(): void
    {
        $current = $this->currentAgent();
        $calls = 0;
        $platform = MockPlatformFactory::createPlatform(static function () use (&$calls) {
            return 1 === ++$calls ? new ToolCallResult([new ToolCall('call-1', 'whoami', [])]) : 'Done.';
        });
        $seen = new \stdClass();
        $tool = new #[AsTool('whoami', 'Who am I')] class($current, $seen) {
            public function __construct(private CurrentAgent $current, private \stdClass $seen)
            {
            }

            public function __invoke(): string
            {
                $this->seen->agent = $this->current->get();

                return 'ok';
            }
        };
        $runner = new SymfonyAiRunner(new ServiceLocator(['mock' => static fn () => $platform]), [$tool], $current);
        $agent = (new Agent(new Company()))->setName('Writer')->setAdapter('symfony_ai')->setAdapterConfig(['platform' => 'mock', 'model' => 'any']);

        $result = $runner->run(new RunContext($agent, '', 'Go'));

        self::assertSame(RunStatus::Succeeded, $result->status, (string) $result->error);
        self::assertSame($agent, $seen->agent);
        self::assertNull($current->get(), 'the caller is only set for the duration of the run');
    }

    public function testRejectedToolInputDoesNotFailTheRunAndReachesTheModel(): void
    {
        $calls = 0;
        $seenByModel = '';
        $platform = MockPlatformFactory::createPlatform(static function ($model, $input) use (&$calls, &$seenByModel) {
            if (1 === ++$calls) {
                return new ToolCallResult([new ToolCall('call-1', 'get_task', [])]);
            }
            $seenByModel = print_r($input, true);

            return 'Corrected.';
        });
        $tool = new #[AsTool('get_task', 'Reads a task')] class() {
            public function __invoke(): string
            {
                return ToolErrors::run(static fn () => throw new \InvalidArgumentException('There is no task 999.'));
            }
        };
        $runner = new SymfonyAiRunner(new ServiceLocator(['mock' => static fn () => $platform]), [$tool], $this->currentAgent());
        $agent = (new Agent(new Company()))->setAdapter('symfony_ai')->setAdapterConfig(['platform' => 'mock', 'model' => 'any']);

        $result = $runner->run(new RunContext($agent, '', 'Go'));

        self::assertSame(RunStatus::Succeeded, $result->status, (string) $result->error);
        self::assertSame('Corrected.', $result->output);
        self::assertStringContainsString('There is no task 999.', $seenByModel);
    }

    private function currentAgent(): CurrentAgent
    {
        return new CurrentAgent(new TokenStorage(), $this->createStub(AgentRepository::class));
    }
}
