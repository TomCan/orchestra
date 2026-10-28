<?php

namespace App\Database;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\Migrations\Event\MigrationsEventArgs;
use Doctrine\Migrations\Events;

/**
 * A migration that goes wrong must never be the only copy of the data.
 */
#[AsDoctrineListener(event: Events::onMigrationsMigrating)]
final class BackupBeforeMigrating
{
    public function __construct(private readonly DatabaseBackup $backup)
    {
    }

    public function onMigrationsMigrating(MigrationsEventArgs $args): void
    {
        $this->backup->backup();
    }
}
