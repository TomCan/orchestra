<?php

namespace App\Runner;

use App\Security\RunTokenManager;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

/**
 * Claude Code CLI on the user's own manually authenticated login; Orchestra never touches credentials.
 * The agent reaches Orchestra through the app's MCP server, authenticated with a signed run token.
 */
final class ClaudeCodeRunner implements AgentRunner
{
    private const MCP_SERVER = 'orchestra';
    private const TIMEOUT_SECONDS = 900;
    private const DEFAULT_PROFILE = 'manager';

    public function __construct(
        private readonly RunTokenManager $tokens,
        #[Autowire(env: 'ORCHESTRA_URL')]
        private readonly string $publicUrl,
        #[Autowire('%kernel.project_dir%/var/agents')]
        private readonly string $agentsDir,
        private readonly PermissionPolicy $permissions,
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

    public function configFields(): array
    {
        return [
            new ConfigField('model', 'Model', help: 'Alias (sonnet, opus, ...) or full name; empty = Claude Code default'),
            new ConfigField('permissionProfile', 'Permission profile', 'choice', default: self::DEFAULT_PROFILE, choices: $this->permissions->profileChoices(), help: 'Role-based allow/deny rules from config/permissions/roles; least privilege by default'),
            new ConfigField('permissionMode', 'Permission mode', 'choice', default: 'dontAsk', choices: [
                'Accept edits' => 'acceptEdits',
                'Plan only' => 'plan',
                'Don\'t ask (deny unlisted)' => 'dontAsk',
                'Auto' => 'auto',
                'Bypass all permissions' => 'bypassPermissions',
            ]),
            new ConfigField('workingDir', 'Working directory', help: 'Absolute path; empty = per-agent directory under var/agents'),
            new ConfigField('maxBudgetUsd', 'Max budget per run (USD)', 'integer', help: 'Optional safety cap'),
        ];
    }

    /**
     * @return list<string>
     */
    public function buildCommand(RunContext $context): array
    {
        $config = $context->agent->getAdapterConfig();
        $mcpConfig = json_encode(['mcpServers' => [self::MCP_SERVER => [
            'type' => 'http',
            'url' => rtrim($this->publicUrl, '/').'/mcp',
            'headers' => ['Authorization' => 'Bearer '.$this->tokens->issue((int) $context->agent->getId(), self::TIMEOUT_SECONDS + 300)],
        ]]], JSON_THROW_ON_ERROR);

        // Passed inline (not written into the working directory) so the agent cannot edit its own permissions.
        $settings = $this->permissions->settings($config['permissionProfile'] ?? self::DEFAULT_PROFILE, $context->project);

        $command = [
            'claude', '-p',
            '--output-format', 'json',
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
                // Always use the user's subscription login, never an API key from this app's environment.
                ['ANTHROPIC_API_KEY' => false, 'ANTHROPIC_AUTH_TOKEN' => false],
                $context->prompt,
                self::TIMEOUT_SECONDS,
            );
            $context->emit('model_request', 'claude -p');
            $process->run();

            return $this->parse($process->getOutput(), $process->getErrorOutput(), $process->getExitCode(), $started);
        } catch (\Throwable $e) {
            return new RunResult(RunStatus::Failed, error: $e->getMessage(), durationMs: $this->elapsed($started));
        }
    }

    private function parse(string $stdout, string $stderr, ?int $exitCode, int $started): RunResult
    {
        $data = json_decode($stdout, true);
        if (!\is_array($data)) {
            return new RunResult(RunStatus::Failed, error: trim($stderr) ?: ('claude exited with code '.$exitCode.' and no JSON output'), durationMs: $this->elapsed($started));
        }

        $text = isset($data['result']) ? (string) $data['result'] : null;
        $failed = ($data['is_error'] ?? false) || 0 !== $exitCode;
        $status = !$failed ? RunStatus::Succeeded
            : (preg_match('/usage limit|rate limit|quota|limit reached/i', (string) $text) ? RunStatus::Parked : RunStatus::Failed);

        return new RunResult(
            $status,
            output: $failed ? null : $text,
            error: $failed ? ($text ?: trim($stderr) ?: 'claude reported an error') : null,
            sessionId: $data['session_id'] ?? null,
            costUsd: isset($data['total_cost_usd']) ? (float) $data['total_cost_usd'] : null,
            inputTokens: $data['usage']['input_tokens'] ?? null,
            outputTokens: $data['usage']['output_tokens'] ?? null,
            durationMs: $data['duration_ms'] ?? $this->elapsed($started),
        );
    }

    private function workingDir(RunContext $context): string
    {
        $dir = $context->agent->getAdapterConfig()['workingDir'] ?? $this->agentsDir.'/'.$context->agent->getId();
        (new Filesystem())->mkdir($dir);

        return $dir;
    }

    private function elapsed(int $started): int
    {
        return intdiv(hrtime(true) - $started, 1_000_000);
    }
}
