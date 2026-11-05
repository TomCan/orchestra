<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261105100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Installed plugins';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE plugin (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, name VARCHAR(64) NOT NULL, version VARCHAR(40) NOT NULL, description CLOB NOT NULL, source VARCHAR(500) NOT NULL, checksum VARCHAR(64) NOT NULL, enabled BOOLEAN DEFAULT 1 NOT NULL, installed_at DATETIME NOT NULL)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_E96E27945E237E06 ON plugin (name)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE plugin');
    }
}
