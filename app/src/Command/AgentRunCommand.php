<?php

namespace App\Command;

use App\Application\SystemPromptBuilder;
use App\Entity\Agent;
use App\Repository\AgentRepository;
use App\Runner\RunContext;
use App\Runner\RunnerRegistry;
use App\Runner\RunStatus;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('app:agent:run', 'Run an agent once with a prompt (no task involved)')]
final class AgentRunCommand
{
    public function __construct(
        private readonly AgentRepository $agents,
        private readonly RunnerRegistry $runners,
        private readonly SystemPromptBuilder $prompts,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Agent id or name')] string $agent,
        #[Argument('What the agent should do (not needed with --show-prompt)')] string $prompt = '',
        #[Option('Print the system prompt the agent would receive and exit, without running it')] bool $showPrompt = false,
    ): int {
        $matches = ctype_digit($agent) ? array_filter([$this->agents->find((int) $agent)]) : $this->agents->findBy(['name' => $agent]);
        if (1 !== \count($matches)) {
            $io->error(\count($matches) > 1
                ? sprintf('%d agents are named "%s"; use an id: %s', \count($matches), $agent, implode(', ', array_map(static fn (Agent $a) => $a->getId(), $matches)))
                : sprintf('No agent "%s".', $agent));

            return 1;
        }
        $found = reset($matches);

        if ($showPrompt) {
            $io->writeln($this->prompts->build($found));

            return 0;
        }
        if ('' === trim($prompt)) {
            $io->error('Give the agent something to do, or use --show-prompt.');

            return 1;
        }

        $io->title(sprintf('%s (%s) via %s', $found->getName(), $found->getTitle(), $found->getAdapter()));
        $result = $this->runners->get($found->getAdapter())->run(new RunContext(
            $found,
            $this->prompts->build($found),
            $prompt,
            static fn (string $type, string $message) => $io->writeln(sprintf('<comment>[%s]</comment> %s', $type, $message), $io::VERBOSITY_VERBOSE),
        ));

        $io->writeln((string) ($result->output ?? ''));
        $io->definitionList(
            ['status' => $result->status->value],
            ['duration' => $result->durationMs.' ms'],
            ['tokens' => sprintf('%s in / %s out', $result->inputTokens ?? '?', $result->outputTokens ?? '?')],
            ['cost' => null === $result->costUsd ? '?' : sprintf('$%.4f', $result->costUsd)],
            ['session' => $result->sessionId ?? '-'],
        );
        if ($result->error) {
            $io->error($result->error);
        }

        return RunStatus::Succeeded === $result->status ? 0 : 1;
    }
}
