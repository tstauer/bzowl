<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260716162115 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add bzowl_news table for the news system';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE bzowl_news (id INT AUTO_INCREMENT NOT NULL, title VARCHAR(256) NOT NULL, author_override VARCHAR(255) DEFAULT NULL, content LONGTEXT NOT NULL, raw_content LONGTEXT NOT NULL, page VARCHAR(100) NOT NULL, created_at DATETIME NOT NULL, author_id INT DEFAULT NULL, INDEX IDX_8AF378B5F675F31B (author_id), INDEX idx_news_page (page), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8');
        $this->addSql('ALTER TABLE bzowl_news ADD CONSTRAINT FK_8AF378B5F675F31B FOREIGN KEY (author_id) REFERENCES bzowl_user (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE bzowl_news DROP FOREIGN KEY FK_8AF378B5F675F31B');
        $this->addSql('DROP TABLE bzowl_news');
    }
}
