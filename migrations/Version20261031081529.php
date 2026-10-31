<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The forms for a new match, message, and news entry carry a one-time key
 * (SubmissionKeyType). It is stored with the entry, together with what was
 * sent and unique per author, so the same form sent twice stores one entry.
 * Existing rows have no key and stay as they are: rows without a key never
 * collide.
 *
 * The single-column indexes on the author columns stay: Doctrine keeps one
 * index for each foreign key, and dropping them would put the schema out of sync.
 */
final class Version20261031081529 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add a one-time submission key, unique per author, to matches, messages, and news';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE bzowl_match ADD submission_key VARCHAR(32) DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX uniq_match_submission ON bzowl_match (created_by, submission_key)');
        $this->addSql('ALTER TABLE bzowl_message ADD submission_key VARCHAR(32) DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX uniq_message_submission ON bzowl_message (sender_id, submission_key)');
        $this->addSql('ALTER TABLE bzowl_news ADD submission_key VARCHAR(32) DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX uniq_news_submission ON bzowl_news (author_id, submission_key)');
    }

    public function down(Schema $schema): void
    {
        // The unique index goes before its column: dropping the column first
        // would leave a unique index on the author alone, which fails for
        // anyone with two entries. The keys are lost, nothing else.
        $this->addSql('DROP INDEX uniq_match_submission ON bzowl_match');
        $this->addSql('ALTER TABLE bzowl_match DROP submission_key');
        $this->addSql('DROP INDEX uniq_message_submission ON bzowl_message');
        $this->addSql('ALTER TABLE bzowl_message DROP submission_key');
        $this->addSql('DROP INDEX uniq_news_submission ON bzowl_news');
        $this->addSql('ALTER TABLE bzowl_news DROP submission_key');
    }
}
