<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227200000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'A match knows its game server';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE bzowl_match ADD server_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE bzowl_match ADD CONSTRAINT FK_AAACF3131844E6B7 FOREIGN KEY (server_id) REFERENCES bzowl_server (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_AAACF3131844E6B7 ON bzowl_match (server_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE bzowl_match DROP FOREIGN KEY FK_AAACF3131844E6B7');
        $this->addSql('DROP INDEX IDX_AAACF3131844E6B7 ON bzowl_match');
        $this->addSql('ALTER TABLE bzowl_match DROP server_id');
    }
}
