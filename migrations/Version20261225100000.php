<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261225100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'The league\'s own texts: every save is a version, and a text may hold an emoji';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE bzowl_static_page_version (id INT AUTO_INCREMENT NOT NULL, page VARCHAR(256) NOT NULL, number INT NOT NULL, raw_content LONGTEXT NOT NULL, content LONGTEXT NOT NULL, created_at DATETIME NOT NULL, author_id INT DEFAULT NULL, UNIQUE INDEX uniq_static_page_version (page, number), INDEX IDX_EE418066F675F31B (author_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE bzowl_static_page_version ADD CONSTRAINT FK_EE418066F675F31B FOREIGN KEY (author_id) REFERENCES bzowl_user (id) ON DELETE SET NULL');
        // "page" keeps utf8mb3: its index would get longer than MySQL allows.
        $this->addSql('ALTER TABLE bzowl_static_pages DEFAULT CHARACTER SET utf8mb4, CHANGE content content LONGTEXT CHARACTER SET utf8mb4 NOT NULL, CHANGE raw_content raw_content LONGTEXT CHARACTER SET utf8mb4 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        // The columns keep utf8mb4: going back would fail on the first emoji.
        $this->addSql('ALTER TABLE bzowl_static_page_version DROP FOREIGN KEY FK_EE418066F675F31B');
        $this->addSql('DROP TABLE bzowl_static_page_version');
    }
}
