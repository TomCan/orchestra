<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261105130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Platform type of an AI connection';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE ai_connection ADD COLUMN type VARCHAR(40) DEFAULT \'openai_compatible\' NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE ai_connection DROP COLUMN type');
    }
}
