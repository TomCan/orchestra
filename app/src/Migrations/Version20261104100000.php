<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261104100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Project keys and per-project task numbers (existing tasks keep their id as number)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE project ADD COLUMN project_key VARCHAR(10) NOT NULL DEFAULT ''");
        $this->addSql('ALTER TABLE project ADD COLUMN task_counter INTEGER NOT NULL DEFAULT 0');
        $this->addSql('ALTER TABLE task ADD COLUMN number INTEGER NOT NULL DEFAULT 0');
        // Existing tasks keep their database id as number; the counter continues after the highest.
        $this->addSql('UPDATE task SET number = id');
        $this->addSql('UPDATE project SET task_counter = COALESCE((SELECT MAX(number) FROM task WHERE task.project_id = project.id), 0)');
    }

    public function postUp(Schema $schema): void
    {
        // Derive a unique key per existing project from its name, then enforce uniqueness.
        $used = [];
        foreach ($this->connection->fetchAllAssociative('SELECT id, name FROM project ORDER BY id') as $row) {
            $words = preg_split('/[^A-Za-z0-9]+/', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $row['name']) ?: '', -1, \PREG_SPLIT_NO_EMPTY) ?: [];
            $base = 1 === \count($words) ? substr($words[0], 0, 4) : implode('', array_map(static fn (string $w) => $w[0], \array_slice($words, 0, 5)));
            $base = strtoupper($base) ?: 'PROJ';
            $key = $base;
            for ($i = 2; isset($used[$key]); ++$i) {
                $key = substr($base, 0, 10 - \strlen((string) $i)).$i;
            }
            $used[$key] = true;
            $this->connection->executeStatement('UPDATE project SET project_key = ? WHERE id = ?', [$key, $row['id']]);
        }
        $this->connection->executeStatement('CREATE UNIQUE INDEX UNIQ_2FB3D0EE18EB714A ON project (project_key)');
        $this->connection->executeStatement('CREATE UNIQUE INDEX task_project_number ON task (project_id, number)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX task_project_number');
        $this->addSql('DROP INDEX UNIQ_2FB3D0EE18EB714A');
        $this->addSql('ALTER TABLE task DROP COLUMN number');
        $this->addSql('ALTER TABLE project DROP COLUMN task_counter');
        $this->addSql('ALTER TABLE project DROP COLUMN project_key');
    }
}
