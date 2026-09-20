<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260919120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add bzowl_match.type (official/fun, default official for legacy rows) and make match-result ratings nullable for unrated matches';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE bzowl_match ADD type VARCHAR(10) DEFAULT 'official' NOT NULL");
        $this->addSql('ALTER TABLE bzowl_match_result CHANGE old_rating old_rating INT DEFAULT NULL, CHANGE new_rating new_rating INT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // Null ratings (fun matches) would violate the restored NOT NULL columns.
        $this->addSql('UPDATE bzowl_match_result SET old_rating = 0 WHERE old_rating IS NULL');
        $this->addSql('UPDATE bzowl_match_result SET new_rating = 0 WHERE new_rating IS NULL');
        $this->addSql('ALTER TABLE bzowl_match_result CHANGE old_rating old_rating INT NOT NULL, CHANGE new_rating new_rating INT NOT NULL');
        $this->addSql('ALTER TABLE bzowl_match DROP type');
    }
}
