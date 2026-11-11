<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261111130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Agent wake-ups: one-shot reminders an agent schedules for itself';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE wakeup (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, run_at DATETIME NOT NULL, message CLOB NOT NULL, status VARCHAR(255) NOT NULL, attempts INTEGER DEFAULT 0 NOT NULL, created_at DATETIME NOT NULL, fired_at DATETIME DEFAULT NULL, agent_id INTEGER NOT NULL, conversation_id INTEGER DEFAULT NULL, task_id INTEGER DEFAULT NULL, CONSTRAINT FK_A3C147613414710B FOREIGN KEY (agent_id) REFERENCES agent (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_A3C147619AC0396 FOREIGN KEY (conversation_id) REFERENCES conversation (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_A3C147618DB60186 FOREIGN KEY (task_id) REFERENCES task (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_A3C147613414710B ON wakeup (agent_id)');
        $this->addSql('CREATE INDEX IDX_A3C147619AC0396 ON wakeup (conversation_id)');
        $this->addSql('CREATE INDEX IDX_A3C147618DB60186 ON wakeup (task_id)');
        $this->addSql('CREATE INDEX IDX_A3C147617B00651C518D64A8 ON wakeup (status, run_at)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE wakeup');
    }
}
