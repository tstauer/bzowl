<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261003114450 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add bzowl_match.created_by and created_at (who entered a match and when; set once, never changed by edits); last_modified_* now only records changes after the entry';
    }

    /**
     * Existing matches take their last change as their entry, and then count as
     * never modified. For legacy matches that is exact: bz-owl kept one user per
     * match and no time, and the importer mapped unknown users to "CTF League
     * System". Matches entered in the new app keep the time of their last change;
     * an earlier edit cannot be told apart from the entry any more.
     */
    public function up(Schema $schema): void
    {
        // Checked before any change: MySQL cannot roll back a half-applied ALTER TABLE.
        // On an empty database ("--write-sql" or "--dry-run" from scratch) the table
        // does not exist yet, and there is nothing to check.
        if ($this->sm->tablesExist(['bzowl_match'])) {
            $withoutUser = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM bzowl_match WHERE last_modified_by IS NULL');
            $this->abortIf(
                $withoutUser > 0,
                sprintf('%d matches have no user in last_modified_by. Set one for each, then run the migration again.', $withoutUser),
            );
        }

        $this->addSql('ALTER TABLE bzowl_match ADD created_at DATETIME DEFAULT NULL, ADD created_by INT DEFAULT NULL');
        $this->addSql('UPDATE bzowl_match SET created_by = last_modified_by, created_at = last_modified_at');
        // "Last modified" now means a change after the entry, and that last change
        // has just become the entry.
        $this->addSql('UPDATE bzowl_match SET last_modified_by = NULL, last_modified_at = NULL');
        $this->addSql('ALTER TABLE bzowl_match MODIFY created_by INT NOT NULL');
        $this->addSql('ALTER TABLE bzowl_match ADD CONSTRAINT FK_AAACF313DE12AB56 FOREIGN KEY (created_by) REFERENCES bzowl_user (id)');
        $this->addSql('CREATE INDEX IDX_AAACF313DE12AB56 ON bzowl_match (created_by)');
    }

    public function down(Schema $schema): void
    {
        // Before this migration, "last modified" also covered the entry.
        $this->addSql('UPDATE bzowl_match SET last_modified_by = created_by, last_modified_at = created_at WHERE last_modified_by IS NULL');
        $this->addSql('ALTER TABLE bzowl_match DROP FOREIGN KEY FK_AAACF313DE12AB56');
        $this->addSql('DROP INDEX IDX_AAACF313DE12AB56 ON bzowl_match');
        $this->addSql('ALTER TABLE bzowl_match DROP created_at, DROP created_by');
    }
}
