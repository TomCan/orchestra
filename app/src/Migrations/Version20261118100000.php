<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261118100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Harness and variables of an AI connection';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE ai_connection ADD COLUMN harness VARCHAR(40) DEFAULT \'symfony_ai\' NOT NULL');
        $this->addSql('ALTER TABLE ai_connection ADD COLUMN variables CLOB DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE ai_connection DROP COLUMN variables');
        $this->addSql('ALTER TABLE ai_connection DROP COLUMN harness');
    }
}
