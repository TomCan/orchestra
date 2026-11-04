<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261104231112 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'AI inference connections (endpoint and credentials) for the Symfony AI harness';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE ai_connection (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, name VARCHAR(120) NOT NULL, preset VARCHAR(40) DEFAULT NULL, base_url VARCHAR(500) NOT NULL, api_key CLOB DEFAULT NULL, auth_header VARCHAR(80) DEFAULT \'Authorization\' NOT NULL, auth_scheme VARCHAR(40) DEFAULT NULL, headers CLOB DEFAULT NULL, created_at DATETIME NOT NULL, company_id INTEGER NOT NULL, CONSTRAINT FK_48D12132979B1AD6 FOREIGN KEY (company_id) REFERENCES company (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_48D12132979B1AD6 ON ai_connection (company_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE ai_connection');
    }
}
