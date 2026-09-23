<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Player ratings: the attributeless join table bzowl_match_result_participant
 * becomes the real entity table bzowl_match_participation, carrying each
 * player's individual ELO rating before/after the match.
 *
 * Existing participant rows are carried over with null ratings: ratings are
 * derived data, and historical participations stay "unrated" until a replay
 * (app:rating:replay) recomputes the chain. Index/constraint names match the
 * Doctrine-generated naming so future schema diffs stay quiet.
 */
final class Version20260922120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Replace join table bzowl_match_result_participant with bzowl_match_participation (player ratings), keeping existing participant rows';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE bzowl_match_participation (id INT AUTO_INCREMENT NOT NULL, old_rating INT DEFAULT NULL, new_rating INT DEFAULT NULL, match_result_id INT NOT NULL, user_id INT NOT NULL, INDEX IDX_D7AC95DE1E16FAE8 (match_result_id), INDEX IDX_D7AC95DEA76ED395 (user_id), UNIQUE INDEX uniq_match_participation (match_result_id, user_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8');
        $this->addSql('ALTER TABLE bzowl_match_participation ADD CONSTRAINT FK_D7AC95DE1E16FAE8 FOREIGN KEY (match_result_id) REFERENCES bzowl_match_result (id)');
        $this->addSql('ALTER TABLE bzowl_match_participation ADD CONSTRAINT FK_D7AC95DEA76ED395 FOREIGN KEY (user_id) REFERENCES bzowl_user (id)');

        // Carry over the recorded participants; their player ratings start
        // null (unrated) and are rebuilt by the rating replay.
        $this->addSql('INSERT INTO bzowl_match_participation (match_result_id, user_id) SELECT match_result_entity_id, user_entity_id FROM bzowl_match_result_participant');

        $this->addSql('DROP TABLE bzowl_match_result_participant');
    }

    public function down(Schema $schema): void
    {
        // Restores the join table exactly as Version20260918182715 created it.
        $this->addSql('CREATE TABLE bzowl_match_result_participant (match_result_entity_id INT NOT NULL, user_entity_id INT NOT NULL, INDEX IDX_E21A177E8501BFB2 (match_result_entity_id), INDEX IDX_E21A177E81C5F0B9 (user_entity_id), PRIMARY KEY (match_result_entity_id, user_entity_id)) DEFAULT CHARACTER SET utf8');
        $this->addSql('ALTER TABLE bzowl_match_result_participant ADD CONSTRAINT FK_E21A177E8501BFB2 FOREIGN KEY (match_result_entity_id) REFERENCES bzowl_match_result (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE bzowl_match_result_participant ADD CONSTRAINT FK_E21A177E81C5F0B9 FOREIGN KEY (user_entity_id) REFERENCES bzowl_user (id) ON DELETE CASCADE');

        // The player ratings are derived data; only the plain assignments return.
        $this->addSql('INSERT INTO bzowl_match_result_participant (match_result_entity_id, user_entity_id) SELECT match_result_id, user_id FROM bzowl_match_participation');

        $this->addSql('DROP TABLE bzowl_match_participation');
    }
}
