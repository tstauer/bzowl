<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261213115023 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Let players get e-mails about unread private messages: their address, what they want, what was sent';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE bzowl_user_email (address VARCHAR(254) DEFAULT NULL, on_since DATETIME DEFAULT NULL, pending_address VARCHAR(254) DEFAULT NULL, pending_since DATETIME DEFAULT NULL, kinds TINYTEXT NOT NULL, user_id INT NOT NULL, PRIMARY KEY (user_id)) DEFAULT CHARACTER SET utf8');
        $this->addSql('ALTER TABLE bzowl_user_email ADD CONSTRAINT FK_E03E239A76ED395 FOREIGN KEY (user_id) REFERENCES bzowl_user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE bzowl_message_recipient ADD emailed_at DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE bzowl_user_email DROP FOREIGN KEY FK_E03E239A76ED395');
        $this->addSql('DROP TABLE bzowl_user_email');
        $this->addSql('ALTER TABLE bzowl_message_recipient DROP emailed_at');
    }
}
