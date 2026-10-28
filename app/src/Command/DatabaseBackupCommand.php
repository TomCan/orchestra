<?php

namespace App\Command;

use App\Database\DatabaseBackup;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('app:db:backup', 'Snapshot the SQLite database into var/backups')]
final class DatabaseBackupCommand
{
    public function __construct(private readonly DatabaseBackup $backup)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $path = $this->backup->backup();
        $path ? $io->success('Backup written to '.$path) : $io->note('Database is empty or does not exist yet; nothing to back up.');

        return 0;
    }
}
