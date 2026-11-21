<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The per-project Claude Code permission overrides are dropped; something harness-independent replaces them later.
 */
final class Version20261121130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Drop the project permission overrides';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE project DROP COLUMN permissions');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE project ADD COLUMN permissions CLOB DEFAULT NULL');
    }
}
