<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261104180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Live run progress on conversations: start time, heartbeat and recent activity';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE conversation ADD COLUMN run_started_at DATETIME DEFAULT NULL');
        $this->addSql('ALTER TABLE conversation ADD COLUMN heartbeat_at DATETIME DEFAULT NULL');
        $this->addSql("ALTER TABLE conversation ADD COLUMN activity CLOB NOT NULL DEFAULT '[]'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE conversation DROP COLUMN activity');
        $this->addSql('ALTER TABLE conversation DROP COLUMN heartbeat_at');
        $this->addSql('ALTER TABLE conversation DROP COLUMN run_started_at');
    }
}
