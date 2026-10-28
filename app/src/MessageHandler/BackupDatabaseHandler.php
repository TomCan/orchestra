<?php

namespace App\MessageHandler;

use App\Database\DatabaseBackup;
use App\Message\BackupDatabase;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class BackupDatabaseHandler
{
    public function __construct(private readonly DatabaseBackup $backup)
    {
    }

    public function __invoke(BackupDatabase $message): void
    {
        $this->backup->backup();
    }
}
