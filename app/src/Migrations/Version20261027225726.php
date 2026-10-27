<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261027225726 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE agent (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, name VARCHAR(120) NOT NULL, title VARCHAR(120) NOT NULL, responsibilities CLOB NOT NULL, instructions CLOB NOT NULL, adapter VARCHAR(40) NOT NULL, adapter_config CLOB NOT NULL, status VARCHAR(255) NOT NULL, created_at DATETIME NOT NULL, company_id INTEGER NOT NULL, reports_to_id INTEGER DEFAULT NULL, CONSTRAINT FK_268B9C9D979B1AD6 FOREIGN KEY (company_id) REFERENCES company (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_268B9C9D9BE3208E FOREIGN KEY (reports_to_id) REFERENCES agent (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_268B9C9D979B1AD6 ON agent (company_id)');
        $this->addSql('CREATE INDEX IDX_268B9C9D9BE3208E ON agent (reports_to_id)');
        $this->addSql('CREATE TABLE company (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, name VARCHAR(120) NOT NULL, mission CLOB DEFAULT NULL, core_values CLOB DEFAULT NULL, goals CLOB DEFAULT NULL, targets CLOB DEFAULT NULL, created_at DATETIME NOT NULL)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE agent');
        $this->addSql('DROP TABLE company');
    }
}
