<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261210213512 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Record when, by whom, and from how many members a team was deactivated, for its page';
    }

    public function up(Schema $schema): void
    {
        // Teams deactivated before this stay without it; their page says only "Deactivated".
        $this->addSql('ALTER TABLE bzowl_team ADD deactivated_at DATETIME DEFAULT NULL, ADD deactivated_by_captain TINYINT DEFAULT 0 NOT NULL, ADD deactivated_member_count INT DEFAULT NULL, ADD deactivated_by_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE bzowl_team ADD CONSTRAINT FK_53C047FABDC76BAA FOREIGN KEY (deactivated_by_id) REFERENCES bzowl_user (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_53C047FABDC76BAA ON bzowl_team (deactivated_by_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE bzowl_team DROP FOREIGN KEY FK_53C047FABDC76BAA');
        $this->addSql('DROP INDEX IDX_53C047FABDC76BAA ON bzowl_team');
        $this->addSql('ALTER TABLE bzowl_team DROP deactivated_at, DROP deactivated_by_captain, DROP deactivated_member_count, DROP deactivated_by_id');
    }
}
