<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260927151446 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add bzowl_user_presence: last presence heartbeat per logged-in player ("Online now" on the player list)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE bzowl_user_presence (last_seen_at DATETIME NOT NULL, user_id INT NOT NULL, INDEX idx_last_seen_at (last_seen_at), PRIMARY KEY (user_id)) DEFAULT CHARACTER SET utf8');
        $this->addSql('ALTER TABLE bzowl_user_presence ADD CONSTRAINT FK_79FFDD99A76ED395 FOREIGN KEY (user_id) REFERENCES bzowl_user (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE bzowl_user_presence DROP FOREIGN KEY FK_79FFDD99A76ED395');
        $this->addSql('DROP TABLE bzowl_user_presence');
    }
}
