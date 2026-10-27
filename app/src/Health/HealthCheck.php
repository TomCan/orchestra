<?php

namespace App\Health;

use Doctrine\DBAL\Connection;
use Symfony\Component\Process\Process;

final class HealthCheck
{
    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    /**
     * @return list<array{name: string, ok: bool, detail: string}>
     */
    public function run(): array
    {
        return [
            $this->check('PHP', fn () => PHP_VERSION),
            $this->check('Database', fn () => 'journal_mode='.$this->connection->fetchOne('PRAGMA journal_mode')),
            $this->check('Claude Code CLI', fn () => $this->claude(['--version'])),
            $this->check('Claude Code login', function () {
                $status = json_decode($this->claude(['auth', 'status']), true, flags: JSON_THROW_ON_ERROR);
                if (!($status['loggedIn'] ?? false)) {
                    throw new \RuntimeException('not authenticated; run `claude` and log in manually');
                }

                return 'logged in ('.($status['authMethod'] ?? 'unknown').')';
            }),
        ];
    }

    /**
     * @param callable(): string $probe
     *
     * @return array{name: string, ok: bool, detail: string}
     */
    private function check(string $name, callable $probe): array
    {
        try {
            return ['name' => $name, 'ok' => true, 'detail' => $probe()];
        } catch (\Throwable $e) {
            return ['name' => $name, 'ok' => false, 'detail' => $e->getMessage()];
        }
    }

    /**
     * @param list<string> $args
     */
    private function claude(array $args): string
    {
        $process = new Process(['claude', ...$args]);
        $process->setTimeout(10);
        $process->mustRun();

        return trim($process->getOutput());
    }
}
