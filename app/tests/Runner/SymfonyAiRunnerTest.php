<?php

namespace App\Tests\Runner;

use App\Ai\Tool\ToolErrors;
use App\Entity\Agent;
use App\Entity\Company;
use App\Entity\Connection;
use App\Inference\EnvResolver;
use App\Inference\PlatformFactory;
use App\Repository\ConnectionRepository;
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
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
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
        $runner = new SymfonyAiRunner(new ServiceLocator(['mock' => static fn () => $platform]), $this->currentAgent(), $this->createStub(ConnectionRepository::class), $this->factory(), new \App\Skill\ToolboxFactory([$tool], new \App\Skill\ToolSkillRegistry([]), new EnvResolver()));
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
        $runner = new SymfonyAiRunner(new ServiceLocator([]), $this->currentAgent(), $this->createStub(ConnectionRepository::class), $this->factory(), new \App\Skill\ToolboxFactory([], new \App\Skill\ToolSkillRegistry([]), new EnvResolver()));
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
        $runner = new SymfonyAiRunner(new ServiceLocator(['mock' => static fn () => $platform]), $current, $this->createStub(ConnectionRepository::class), $this->factory(), new \App\Skill\ToolboxFactory([$tool], new \App\Skill\ToolSkillRegistry([]), new EnvResolver()));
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
        $runner = new SymfonyAiRunner(new ServiceLocator(['mock' => static fn () => $platform]), $this->currentAgent(), $this->createStub(ConnectionRepository::class), $this->factory(), new \App\Skill\ToolboxFactory([$tool], new \App\Skill\ToolSkillRegistry([]), new EnvResolver()));
        $agent = (new Agent(new Company()))->setAdapter('symfony_ai')->setAdapterConfig(['platform' => 'mock', 'model' => 'any']);

        $result = $runner->run(new RunContext($agent, '', 'Go'));

        self::assertSame(RunStatus::Succeeded, $result->status, (string) $result->error);
        self::assertSame('Corrected.', $result->output);
        self::assertStringContainsString('There is no task 999.', $seenByModel);
    }

    public function testRunsOnAConnectionWithItsResolvedCredentials(): void
    {
        $_SERVER['TEST_HF_KEY'] = 'hf_secret';
        $requests = [];
        $http = new MockHttpClient(static function (string $method, string $url, array $options) use (&$requests) {
            $requests[] = [$url, $options['normalized_headers']['authorization'][0] ?? null, $options['normalized_headers']['x-project'][0] ?? null, json_decode($options['body'], true)['stream'] ?? false];

            // The reply is streamed, so the page can show it as it is written.
            return new MockResponse(self::sse([
                ['choices' => [['index' => 0, 'delta' => ['role' => 'assistant', 'content' => 'Hello ']]]],
                ['choices' => [['index' => 0, 'delta' => ['content' => 'from HF'], 'finish_reason' => 'stop']]],
                ['choices' => [], 'usage' => ['prompt_tokens' => 3, 'completion_tokens' => 4, 'total_tokens' => 7]],
            ])."data: [DONE]\n\n", ['response_headers' => ['content-type' => 'text/event-stream']]);
        });
        $connection = (new Connection(new Company()))->setName('HF')->setBaseUrl('https://router.huggingface.co/v1')
            ->setVariables("# the connection's own variables feed its settings\nHF_KEY=\${TEST_HF_KEY}")->setApiKey('${HF_KEY}')->setHeaders('X-Project: video');
        $repository = $this->createStub(ConnectionRepository::class);
        $repository->method('find')->willReturn($connection);
        $runner = new SymfonyAiRunner(new ServiceLocator([]), $this->currentAgent(), $repository, new PlatformFactory(new EnvResolver(), $http, new \App\Inference\PlatformTypes([new \App\Inference\OpenAiCompatiblePlatformType()])), new \App\Skill\ToolboxFactory([], new \App\Skill\ToolSkillRegistry([]), new EnvResolver()));
        $agent = (new Agent(new Company()))->setAdapter('symfony_ai')->setAdapterConfig(['connection' => '7', 'model' => 'org/model']);

        $deltas = [];
        $result = $runner->run(new RunContext($agent, '', 'Hi', static function (string $type, string $message) use (&$deltas): void {
            if (\in_array($type, ['delta', 'draft_reset'], true)) {
                $deltas[] = [$type, $message];
            }
        }));

        self::assertSame(RunStatus::Succeeded, $result->status, (string) $result->error);
        self::assertSame('Hello from HF', $result->output);
        self::assertSame(4, $result->outputTokens);
        self::assertSame([['draft_reset', ''], ['delta', 'Hello '], ['delta', 'from HF']], $deltas);
        self::assertSame(['https://router.huggingface.co/v1/chat/completions', 'Authorization: Bearer hf_secret', 'X-Project: video', true], $requests[0]);
    }

    public function testRunsOnAnAnthropicConnection(): void
    {
        $_SERVER['TEST_ANTHROPIC_KEY'] = 'sk-ant-secret';
        $requests = [];
        $http = new MockHttpClient(static function (string $method, string $url, array $options) use (&$requests) {
            $requests[] = [$url, $options['normalized_headers']['x-api-key'][0] ?? null, $options['normalized_headers']['authorization'][0] ?? null];

            return new MockResponse(self::sse([
                ['type' => 'message_start', 'message' => ['id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-sonnet-4-5', 'content' => [], 'usage' => ['input_tokens' => 3, 'output_tokens' => 0]]],
                ['type' => 'content_block_start', 'index' => 0, 'content_block' => ['type' => 'text', 'text' => '']],
                ['type' => 'content_block_delta', 'index' => 0, 'delta' => ['type' => 'text_delta', 'text' => 'Hello ']],
                ['type' => 'content_block_delta', 'index' => 0, 'delta' => ['type' => 'text_delta', 'text' => 'from Claude']],
                ['type' => 'content_block_stop', 'index' => 0],
                ['type' => 'message_delta', 'delta' => ['stop_reason' => 'end_turn'], 'usage' => ['output_tokens' => 4]],
                ['type' => 'message_stop'],
            ], true), ['response_headers' => ['content-type' => 'text/event-stream']]);
        });
        // The preset's URL has no /v1; a pasted one with /v1 must work too.
        foreach (['https://api.anthropic.com', 'https://proxy.test/anthropic/v1/'] as $baseUrl) {
            $connection = (new Connection(new Company()))->setName('Claude')->setType('anthropic')->setBaseUrl($baseUrl)->setApiKey('${TEST_ANTHROPIC_KEY}');
            $repository = $this->createStub(ConnectionRepository::class);
            $repository->method('find')->willReturn($connection);
            $types = new \App\Inference\PlatformTypes([new \App\Inference\OpenAiCompatiblePlatformType(), new \App\Inference\AnthropicPlatformType()]);
            $runner = new SymfonyAiRunner(new ServiceLocator([]), $this->currentAgent(), $repository, new PlatformFactory(new EnvResolver(), $http, $types), new \App\Skill\ToolboxFactory([], new \App\Skill\ToolSkillRegistry([]), new EnvResolver()));
            $agent = (new Agent(new Company()))->setAdapter('symfony_ai')->setAdapterConfig(['connection' => '7', 'model' => 'claude-sonnet-4-5']);

            $result = $runner->run(new RunContext($agent, 'Be brief.', 'Hi'));

            self::assertSame(RunStatus::Succeeded, $result->status, (string) $result->error);
            self::assertSame('Hello from Claude', $result->output);
        }
        self::assertSame(['https://api.anthropic.com/v1/messages', 'x-api-key: sk-ant-secret', null], $requests[0]);
        self::assertSame('https://proxy.test/anthropic/v1/messages', $requests[1][0]);
    }

    public function testUnknownConnectionTypeFailsTheRunWithAClearMessage(): void
    {
        $connection = (new Connection(new Company()))->setName('X')->setType('gone')->setBaseUrl('https://x.test');
        $repository = $this->createStub(ConnectionRepository::class);
        $repository->method('find')->willReturn($connection);
        $runner = new SymfonyAiRunner(new ServiceLocator([]), $this->currentAgent(), $repository, $this->factory(), new \App\Skill\ToolboxFactory([], new \App\Skill\ToolSkillRegistry([]), new EnvResolver()));
        $agent = (new Agent(new Company()))->setAdapter('symfony_ai')->setAdapterConfig(['connection' => '1', 'model' => 'm']);

        $result = $runner->run(new RunContext($agent, '', 'Hi'));

        self::assertSame(RunStatus::Failed, $result->status);
        self::assertStringContainsString('Unknown connection type "gone"', (string) $result->error);
    }

    public function testUndefinedVariableFailsTheRunWithAClearMessage(): void
    {
        $connection = (new Connection(new Company()))->setName('X')->setBaseUrl('https://x.test/v1')->setApiKey('${NOPE_NOT_SET}');
        $repository = $this->createStub(ConnectionRepository::class);
        $repository->method('find')->willReturn($connection);
        $runner = new SymfonyAiRunner(new ServiceLocator([]), $this->currentAgent(), $repository, $this->factory(), new \App\Skill\ToolboxFactory([], new \App\Skill\ToolSkillRegistry([]), new EnvResolver()));
        $agent = (new Agent(new Company()))->setAdapter('symfony_ai')->setAdapterConfig(['connection' => '1', 'model' => 'm']);

        $result = $runner->run(new RunContext($agent, '', 'Hi'));

        self::assertSame(RunStatus::Failed, $result->status);
        self::assertStringContainsString('${NOPE_NOT_SET}', (string) $result->error);
    }

    public function testRefusesAConnectionOfAnotherHarness(): void
    {
        $connection = (new Connection(new Company()))->setName('Claude login')->setHarness('claude_code');
        $repository = $this->createStub(ConnectionRepository::class);
        $repository->method('find')->willReturn($connection);
        $runner = new SymfonyAiRunner(new ServiceLocator([]), $this->currentAgent(), $repository, $this->factory(), new \App\Skill\ToolboxFactory([], new \App\Skill\ToolSkillRegistry([]), new EnvResolver()));
        $agent = (new Agent(new Company()))->setAdapter('symfony_ai')->setAdapterConfig(['connection' => '1', 'model' => 'm']);

        $result = $runner->run(new RunContext($agent, '', 'Hi'));

        self::assertSame(RunStatus::Failed, $result->status);
        self::assertStringContainsString('for another harness', (string) $result->error);
    }

    /**
     * A server-sent event stream of the given JSON events (named after their type, as Anthropic does, when $named).
     *
     * @param list<array<string, mixed>> $events
     */
    private static function sse(array $events, bool $named = false): string
    {
        return implode('', array_map(
            static fn (array $e) => ($named ? 'event: '.$e['type']."\n" : '').'data: '.json_encode($e)."\n\n",
            $events,
        ));
    }

    private function factory(): PlatformFactory
    {
        return new PlatformFactory(new EnvResolver(), new MockHttpClient(), new \App\Inference\PlatformTypes([new \App\Inference\OpenAiCompatiblePlatformType(), new \App\Inference\AnthropicPlatformType()]));
    }

    private function currentAgent(): CurrentAgent
    {
        return new CurrentAgent(new TokenStorage(), $this->createStub(AgentRepository::class));
    }
}
