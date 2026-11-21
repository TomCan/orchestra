<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261121120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'The reply being written, streamed to the conversation page while the agent works';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE conversation ADD COLUMN draft CLOB DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE conversation DROP COLUMN draft');
    }
}
