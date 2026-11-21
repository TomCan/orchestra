<?php

namespace App\Runner;

use App\Security\RunTokenManager;
use App\Inference\EnvResolver;
use App\Repository\ConnectionRepository;
use App\Skill\SkillMaterializer;
use App\Skill\ToolSkillRegistry;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

/**
 * Claude Code CLI, by default on the user's own manually authenticated login; Orchestra never touches credentials.
 * A connection can set the CLI's environment instead (another config dir/login, an API key, a gateway URL, ...).
 * The agent reaches Orchestra through the app's MCP server, authenticated with a signed run token.
 */
final class ClaudeCodeRunner implements UsesConnections
{
    private const MCP_SERVER = 'orchestra';
    private const TIMEOUT_SECONDS = 900;
    private const DEFAULT_PROFILE = 'manager';
    private const HEARTBEAT_SECONDS = 5;

    public function __construct(
        private readonly RunTokenManager $tokens,
        #[Autowire(env: 'ORCHESTRA_URL')]
        private readonly string $publicUrl,
        /** Where agents get their own working directory: outside the repository, so Claude Code does not share the repository's memory with them. */
        #[Autowire('%app.agents_dir%')]
        private readonly string $agentsDir,
        private readonly PermissionPolicy $permissions,
        private readonly SkillMaterializer $skills,
        private readonly ToolSkillRegistry $toolSkills,
        private readonly EnvResolver $env,
        private readonly ConnectionRepository $connections,
        #[Autowire('%kernel.logs_dir%')]
        private readonly ?string $logsDir = null,
    ) {
    }

    public static function key(): string
    {
        return 'claude_code';
    }

    public function label(): string
    {
        return 'Claude Code (CLI)';
    }

    public function connectionHelp(): string
    {
        return 'Environment variables the claude CLI runs with, e.g. CLAUDE_CONFIG_DIR for another login, or ANTHROPIC_API_KEY / ANTHROPIC_BASE_URL to use an API key or gateway instead of a subscription. Agents without a connection use your own login.';
    }

    public function configFields(): array
    {
        $choices = [];
        foreach ($this->connections->findByHarness(self::key()) as $connection) {
            $choices[$connection->getName()] = (string) $connection->getId();
        }

        return [
            new ConfigField('connection', 'Connection', 'choice', choices: $choices, help: 'Environment for the CLI, managed under Connections', placeholder: '— none: your own Claude login —'),
            new ConfigField('model', 'Model', help: 'Alias (sonnet, opus, ...) or full name; empty = Claude Code default'),
            new ConfigField('permissionProfile', 'Permission profile', 'choice', default: self::DEFAULT_PROFILE, choices: $this->permissions->profileChoices(), help: 'Role-based allow/deny rules from config/permissions/roles; least privilege by default'),
            new ConfigField('permissionMode', 'Permission mode', 'choice', default: 'dontAsk', choices: [
                'Accept edits' => 'acceptEdits',
                'Plan only' => 'plan',
                'Don\'t ask (deny unlisted)' => 'dontAsk',
                'Auto' => 'auto',
                'Bypass all permissions' => 'bypassPermissions',
            ]),
            new ConfigField('workingDir', 'Working directory', help: 'Absolute path; empty = the agent\'s own directory under ~/.orchestra/agents'),
            new ConfigField('maxBudgetUsd', 'Max budget per run (USD)', 'integer', help: 'Optional safety cap'),
        ];
    }

    /**
     * @return list<string>
     */
    public function buildCommand(RunContext $context): array
    {
        $config = $context->agent->getAdapterConfig();
        $servers = [self::MCP_SERVER => [
            'type' => 'http',
            'url' => rtrim($this->publicUrl, '/').'/mcp',
            'headers' => ['Authorization' => 'Bearer '.$this->tokens->issue((int) $context->agent->getId(), self::TIMEOUT_SECONDS + 300, $context->conversationId)],
        ]];

        // Passed inline (not written into the working directory) so the agent cannot edit its own permissions.
        $settings = $this->permissions->settings($config['permissionProfile'] ?? self::DEFAULT_PROFILE, $context->project);

        // Tool skills the owner assigned to this agent: their servers are added and their tools allowed.
        foreach ($this->toolSkills->resolve($context->agent->getToolSkills()) as $skill) {
            $server = $skill->server->resolve($this->env);
            $servers[$skill->alias()] = null !== $server->command
                ? array_filter(['type' => 'stdio', 'command' => $server->command, 'args' => $server->args, 'env' => $server->env ?: null])
                : array_filter(['type' => 'http', 'url' => $server->url, 'headers' => $server->headers ?: null]);
            $settings['permissions']['allow'][] = 'mcp__'.$skill->alias();
        }
        $mcpConfig = json_encode(['mcpServers' => $servers], JSON_THROW_ON_ERROR);

        $command = [
            'claude', '-p',
            // One JSON event per line, so progress can be reported while the agent works.
            '--output-format', 'stream-json', '--verbose',
            // Also the reply's text as it is generated (stream_event), so the page can show it being written.
            '--include-partial-messages',
            '--append-system-prompt', $context->systemPrompt,
            '--mcp-config', $mcpConfig,
            '--strict-mcp-config',
            '--settings', json_encode($settings, JSON_THROW_ON_ERROR),
            '--permission-mode', (string) ($config['permissionMode'] ?? 'dontAsk'),
        ];
        foreach ($settings['permissions']['additionalDirectories'] as $directory) {
            array_push($command, '--add-dir', $directory);
        }
        if (null !== $context->sessionId) {
            array_push($command, '--resume', $context->sessionId);
        }
        if (!empty($config['model'])) {
            array_push($command, '--model', (string) $config['model']);
        }
        if (!empty($config['maxBudgetUsd'])) {
            array_push($command, '--max-budget-usd', (string) $config['maxBudgetUsd']);
        }

        return $command;
    }

    public function run(RunContext $context): RunResult
    {
        $started = hrtime(true);

        try {
            $process = new Process(
                $this->buildCommand($context),
                $this->workingDir($context),
                $this->environment($context),
                $context->prompt,
                self::TIMEOUT_SECONDS,
            );
            $context->emit('started', 'Claude Code started');

            $buffer = '';
            $lines = [];
            $onOutput = function (string $type, string $chunk) use (&$buffer, &$lines, $context): void {
                if (Process::OUT !== $type) {
                    return;
                }
                $buffer .= $chunk;
                while (false !== ($end = strpos($buffer, "\n"))) {
                    $line = trim(substr($buffer, 0, $end));
                    $buffer = substr($buffer, $end + 1);
                    if ('' !== $line) {
                        $lines[] = $line;
                        $this->announce($line, $context);
                    }
                }
            };

            $process->start($onOutput);
            $lastBeat = hrtime(true);
            while ($process->isRunning()) {
                $process->checkTimeout();
                if (hrtime(true) - $lastBeat >= self::HEARTBEAT_SECONDS * 1_000_000_000) {
                    $context->emit('heartbeat', '');
                    $lastBeat = hrtime(true);
                }
                usleep(200_000);
            }
            $onOutput(Process::OUT, "\n"); // a final line without trailing newline

            $result = $this->parse($lines, $process->getErrorOutput(), $process->getExitCode(), $started);
            if (RunStatus::Succeeded !== $result->status) {
                $this->logFailure($context, $result, $lines, $process->getErrorOutput(), $process->getExitCode());
            }

            return $result;
        } catch (\Throwable $e) {
            return new RunResult(RunStatus::Failed, error: $e->getMessage(), durationMs: $this->elapsed($started));
        }
    }

    /**
     * Changes to the inherited environment: never an API key from this app's own environment (so the user's subscription
     * login is used), unless the agent's connection sets one explicitly. A connection's variables are added as they are.
     *
     * @return array<string, string|false> false unsets a variable
     *
     * @throws \RuntimeException when the connection is gone, is for another harness, or a variable cannot be resolved
     */
    public function environment(RunContext $context): array
    {
        $env = ['ANTHROPIC_API_KEY' => false, 'ANTHROPIC_AUTH_TOKEN' => false];
        $id = $context->agent->getAdapterConfig()['connection'] ?? null;
        if (null === $id || '' === $id) {
            return $env;
        }
        $connection = $this->connections->find((int) $id)
            ?? throw new \RuntimeException(sprintf('Connection %s no longer exists; pick another one for this agent.', $id));
        if (self::key() !== $connection->getHarness()) {
            throw new \RuntimeException(sprintf('Connection "%s" is for another harness; pick a Claude Code connection for this agent.', $connection->getName()));
        }

        return $this->env->resolveAll($connection->variableMap()) + $env;
    }

    /**
     * Turns one stream-json event into a human-readable progress line (assistant text, tool calls).
     */
    private function announce(string $line, RunContext $context): void
    {
        $event = json_decode($line, true);
        if (!\is_array($event)) {
            return;
        }
        if ('system' === ($event['type'] ?? null) && 'init' === ($event['subtype'] ?? null)) {
            $context->emit('session', 'Session ready');

            return;
        }
        if ('stream_event' === ($event['type'] ?? null)) {
            $this->streamDraft($event, $context);

            return;
        }
        if ('assistant' !== ($event['type'] ?? null)) {
            return;
        }
        foreach ($event['message']['content'] ?? [] as $block) {
            if ('tool_use' === ($block['type'] ?? null)) {
                $context->emit('tool_call', $this->describeTool((string) ($block['name'] ?? '?'), (array) ($block['input'] ?? [])));
            } elseif ('text' === ($block['type'] ?? null) && '' !== trim((string) $block['text'])) {
                $context->emit('message', trim((string) $block['text']));
            }
        }
    }

    /**
     * The reply as it is written: each model message starts a fresh draft, its text blocks are appended as they stream.
     * A subagent's own messages (parent_tool_use_id set) are not the reply and are skipped.
     *
     * @param array<string, mixed> $event
     */
    private function streamDraft(array $event, RunContext $context): void
    {
        if (null !== ($event['parent_tool_use_id'] ?? null)) {
            return;
        }
        $inner = (array) ($event['event'] ?? []);
        match ($inner['type'] ?? null) {
            'message_start' => $context->emit('draft_reset', ''),
            'content_block_start' => 'text' === ($inner['content_block']['type'] ?? null) && ($inner['index'] ?? 0) > 0
                ? $context->emit('delta', "\n\n")
                : null,
            'content_block_delta' => 'text_delta' === ($inner['delta']['type'] ?? null) && '' !== (string) ($inner['delta']['text'] ?? '')
                ? $context->emit('delta', (string) $inner['delta']['text'])
                : null,
            default => null,
        };
    }

    private function describeTool(string $name, array $input): string
    {
        $name = preg_replace('/^mcp__[^_]+__/', '', $name);
        $detail = $input['description'] ?? $input['file_path'] ?? $input['path'] ?? $input['command'] ?? $input['pattern'] ?? $input['title'] ?? null;

        return \is_string($detail) && '' !== $detail ? $name.': '.$detail : $name;
    }

    /**
     * @param list<string> $lines
     */
    private function resultEvent(array $lines): string
    {
        foreach (array_reverse($lines) as $line) {
            if ('result' === (json_decode($line, true)['type'] ?? null)) {
                return $line;
            }
        }

        return '';
    }

    /**
     * @param list<string> $lines the stream-json events of the run
     */
    private function parse(array $lines, string $stderr, ?int $exitCode, int $started): RunResult
    {
        $data = json_decode($this->resultEvent($lines), true);
        if (!\is_array($data)) {
            return new RunResult(RunStatus::Failed, error: trim($stderr) ?: ('claude exited with code '.$exitCode.' and no JSON output'), durationMs: $this->elapsed($started));
        }

        $text = isset($data['result']) ? (string) $data['result'] : null;
        $failed = ($data['is_error'] ?? false) || 0 !== $exitCode;
        $status = !$failed ? RunStatus::Succeeded
            : ($this->hitUsageLimit($data, $lines) ? RunStatus::Parked : RunStatus::Failed);
        $resetsAt = RunStatus::Parked === $status ? $this->limitResetsAt($lines) : null;

        return new RunResult(
            $status,
            output: $failed ? null : $text,
            error: $failed ? ($text ?: trim($stderr) ?: 'claude reported an error') : null,
            sessionId: $data['session_id'] ?? null,
            costUsd: isset($data['total_cost_usd']) ? (float) $data['total_cost_usd'] : null,
            inputTokens: $data['usage']['input_tokens'] ?? null,
            outputTokens: $data['usage']['output_tokens'] ?? null,
            durationMs: $data['duration_ms'] ?? $this->elapsed($started),
            retryAfter: null === $resetsAt ? null : new \DateTimeImmutable('@'.$resetsAt),
        );
    }

    /**
     * A subscription usage limit (5-hour, weekly, ...), recognised by the CLI's structured fields only:
     * the wording changes between versions and matching it misreads ordinary failures.
     *
     * @param list<string> $lines
     */
    private function hitUsageLimit(array $result, array $lines): bool
    {
        if ('usage_limit_reached' === ($result['api_error'] ?? null)) {
            return true;
        }
        foreach ($lines as $line) {
            $event = json_decode($line, true);
            if ('rate_limit_event' === ($event['type'] ?? null) && 'rejected' === ($event['rate_limit_info']['status'] ?? null)) {
                return true;
            }
        }

        return false;
    }

    /**
     * When every rejected window (5-hour, weekly, ...) has reset: the latest of their reset times, as a Unix timestamp.
     *
     * @param list<string> $lines
     */
    private function limitResetsAt(array $lines): ?int
    {
        $resets = [];
        foreach ($lines as $line) {
            $event = json_decode($line, true);
            $info = 'rate_limit_event' === ($event['type'] ?? null) ? ($event['rate_limit_info'] ?? null) : null;
            if (!\is_array($info) || 'rejected' !== ($info['status'] ?? null)) {
                continue;
            }
            $resets[] = $info['resetsAt'] ?? null;
            foreach ($info['unifiedWindows'] ?? [] as $window) {
                if ('rejected' === ($window['status'] ?? null)) {
                    $resets[] = $window['resetsAt'] ?? null;
                }
            }
        }
        $resets = array_filter($resets, 'is_int');

        return $resets ? max($resets) : null;
    }

    private function workingDir(RunContext $context): string
    {
        $custom = $context->agent->getAdapterConfig()['workingDir'] ?? null;
        $dir = $custom ?? $this->agentsDir.'/'.$context->agent->getUuid()->toRfc4122();
        (new Filesystem())->mkdir($dir);
        // Only in the directory Orchestra owns; a user-chosen directory is left alone (skills still load through MCP).
        $custom || $this->skills->sync($context->agent, $dir);

        return $dir;
    }

    /**
     * Keeps the raw CLI output of a failed run, so error shapes (usage limits, auth, crashes) can be studied and detected.
     *
     * @param list<string> $lines
     */
    private function logFailure(RunContext $context, RunResult $result, array $lines, string $stderr, ?int $exitCode): void
    {
        $entry = sprintf(
            "=== %s agent=%d status=%s exit=%s\nerror: %s\n--- stdout (last 20 events)\n%s\n--- stderr\n%s\n\n",
            date(\DATE_ATOM),
            $context->agent->getId(),
            $result->status->value,
            $exitCode ?? 'null',
            $result->error ?? '',
            implode("\n", \array_slice($lines, -20)),
            trim($stderr),
        );
        if (null === $this->logsDir) {
            return;
        }
        try {
            (new Filesystem())->appendToFile($this->logsDir.'/claude-runs.log', $entry);
        } catch (\Throwable) {
            // Logging must never break a run.
        }
    }

    private function elapsed(int $started): int
    {
        return intdiv(hrtime(true) - $started, 1_000_000);
    }
}
