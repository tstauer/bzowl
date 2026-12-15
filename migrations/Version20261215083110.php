<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261215083110 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Bans from league matches: who, why, until when, and who lifted them early';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE bzowl_user_ban (id INT AUTO_INCREMENT NOT NULL, reason LONGTEXT NOT NULL, created_at DATETIME DEFAULT NULL, ends_at DATETIME DEFAULT NULL, lifted_at DATETIME DEFAULT NULL, user_id INT NOT NULL, created_by_id INT DEFAULT NULL, lifted_by_id INT DEFAULT NULL, INDEX IDX_3B8698B6A76ED395 (user_id), INDEX IDX_3B8698B6B03A8386 (created_by_id), INDEX IDX_3B8698B67A4D02A7 (lifted_by_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE bzowl_user_ban ADD CONSTRAINT FK_3B8698B6A76ED395 FOREIGN KEY (user_id) REFERENCES bzowl_user (id)');
        $this->addSql('ALTER TABLE bzowl_user_ban ADD CONSTRAINT FK_3B8698B6B03A8386 FOREIGN KEY (created_by_id) REFERENCES bzowl_user (id)');
        $this->addSql('ALTER TABLE bzowl_user_ban ADD CONSTRAINT FK_3B8698B67A4D02A7 FOREIGN KEY (lifted_by_id) REFERENCES bzowl_user (id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE bzowl_user_ban DROP FOREIGN KEY FK_3B8698B6A76ED395');
        $this->addSql('ALTER TABLE bzowl_user_ban DROP FOREIGN KEY FK_3B8698B6B03A8386');
        $this->addSql('ALTER TABLE bzowl_user_ban DROP FOREIGN KEY FK_3B8698B67A4D02A7');
        $this->addSql('DROP TABLE bzowl_user_ban');
    }
}
