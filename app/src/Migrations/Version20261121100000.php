<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Symfony\Component\Uid\Uuid;

/**
 * SQLite cannot add a NOT NULL column without a default, so the column stays nullable in the database; every row gets a
 * uuid here and every new agent gets one in its constructor.
 */
final class Version20261121100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'A uuid per agent, used for its working directory';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE agent ADD COLUMN uuid BLOB DEFAULT NULL');
    }

    public function postUp(Schema $schema): void
    {
        foreach ($this->connection->fetchFirstColumn('SELECT id FROM agent WHERE uuid IS NULL') as $id) {
            $this->connection->update('agent', ['uuid' => Uuid::v7()->toBinary()], ['id' => $id], ['uuid' => ParameterType::BINARY]);
        }
        $this->connection->executeStatement('CREATE UNIQUE INDEX UNIQ_268B9C9DD17F50A6 ON agent (uuid)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX UNIQ_268B9C9DD17F50A6');
        $this->addSql('ALTER TABLE agent DROP COLUMN uuid');
    }
}
