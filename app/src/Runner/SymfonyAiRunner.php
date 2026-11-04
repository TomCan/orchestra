<?php

namespace App\Runner;

use App\Entity\MessageRole;
use App\Inference\PlatformFactory;
use App\Repository\ConnectionRepository;
use App\Security\CurrentAgent;
use Symfony\AI\Agent\Agent;
use Symfony\AI\Agent\Execution\Update\Progress;
use Symfony\AI\Agent\InputProcessor\SystemPromptInputProcessor;
use Symfony\AI\Agent\Toolbox\FaultTolerantToolbox;
use Symfony\AI\Agent\Toolbox\Toolbox;
use Symfony\AI\Platform\Message\Message;
use Symfony\AI\Platform\Message\MessageBag;
use Symfony\AI\Platform\PlatformInterface;
use Symfony\AI\Platform\TokenUsage\TokenUsageInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;
use Symfony\Component\DependencyInjection\ServiceLocator;

/**
 * In-process Symfony AI agent on an OpenAI-compatible inference service, reached through a Connection.
 *
 * Agents saved with a `platform` setting (a bundle-configured ai.platform service) keep working.
 */
final class SymfonyAiRunner implements AgentRunner
{
    /**
     * @param ServiceLocator<PlatformInterface> $platforms configured ai.platform services, indexed by platform name
     * @param iterable<object>                  $tools     #[AsTool] services made available to every native agent
     */
    public function __construct(
        #[AutowireLocator('ai.platform', indexAttribute: 'name')]
        private readonly ServiceLocator $platforms,
        #[AutowireIterator('ai.tool')]
        private readonly iterable $tools,
        private readonly CurrentAgent $currentAgent,
        private readonly ConnectionRepository $connections,
        private readonly PlatformFactory $platformFactory,
    ) {
    }

    public static function key(): string
    {
        return 'symfony_ai';
    }

    public function label(): string
    {
        return 'Symfony AI (native)';
    }

    public function configFields(): array
    {
        $choices = [];
        foreach ($this->connections->findBy([], ['name' => 'ASC']) as $connection) {
            $choices[$connection->getName()] = (string) $connection->getId();
        }

        return [
            new ConfigField('connection', 'Connection', 'choice', required: true, choices: $choices, help: 'Endpoint and credentials, managed under Connections'),
            new ConfigField('model', 'Model', required: true, help: 'Model name as the service knows it, e.g. meta-llama/Llama-3.3-70B-Instruct'),
            new ConfigField('maxToolCalls', 'Max tool calls per run', 'integer', default: 50),
        ];
    }

    public function run(RunContext $context): RunResult
    {
        $started = hrtime(true);
        $config = $context->agent->getAdapterConfig();

        try {
            $model = $config['model'] ?? throw new \RuntimeException('No model configured for this agent.');
            $platform = $this->platform($config);

            $agent = new Agent(
                $platform,
                $model,
                [new SystemPromptInputProcessor($context->systemPrompt)],
                [],
                'agent-'.$context->agent->getId(),
                new FaultTolerantToolbox(new Toolbox($this->tools)),
                maxToolCalls: (int) ($config['maxToolCalls'] ?? 50),
            );

            // Tools run while the result is consumed, so the whole call happens as the agent.
            [$output, $usage] = $this->currentAgent->runAs($context->agent, function () use ($agent, $context) {
                $execution = $agent->call($this->messages($context))->onProgress(
                    static fn (Progress $p) => $context->emit($p->getStage(), $p->getMessage()),
                );

                return [$execution->getContent(), $execution->getMetadata()->get('token_usage')];
            });

            return new RunResult(
                RunStatus::Succeeded,
                output: \is_string($output) ? $output : null,
                inputTokens: $usage instanceof TokenUsageInterface ? $usage->getPromptTokens() : null,
                outputTokens: $usage instanceof TokenUsageInterface ? $usage->getCompletionTokens() : null,
                durationMs: $this->elapsed($started),
            );
        } catch (\Throwable $e) {
            return new RunResult(RunStatus::Failed, error: $e->getMessage(), durationMs: $this->elapsed($started));
        }
    }

    /** @param array<string, mixed> $config */
    private function platform(array $config): PlatformInterface
    {
        if (isset($config['connection'])) {
            $connection = $this->connections->find((int) $config['connection'])
                ?? throw new \RuntimeException(sprintf('Connection %s no longer exists; pick another one for this agent.', $config['connection']));

            return $this->platformFactory->create($connection);
        }

        $name = $config['platform'] ?? throw new \RuntimeException('No connection configured for this agent.');

        return $this->platforms->has($name)
            ? $this->platforms->get($name)
            : throw new \RuntimeException(sprintf('Unknown platform "%s".', $name));
    }

    /** The platform is stateless, so every turn replays the conversation. */
    private function messages(RunContext $context): MessageBag
    {
        $messages = [];
        foreach ($context->history as $past) {
            match ($past->getRole()) {
                MessageRole::User => $messages[] = Message::ofUser($past->getContent()),
                MessageRole::Agent => $messages[] = Message::ofAssistant($past->getContent()),
                MessageRole::Notice, MessageRole::Artifact => null,
            };
        }
        $messages[] = Message::ofUser($context->prompt);

        return new MessageBag(...$messages);
    }

    private function elapsed(int $started): int
    {
        return intdiv(hrtime(true) - $started, 1_000_000);
    }
}
