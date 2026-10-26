<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Team names may have up to 50 characters instead of 30. The form allowed
 * longer names than the column held, so they ended on an error page; the
 * form now checks the same 50 (TeamNameType). Existing names stay as they are.
 */
final class Version20261026210000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Widen bzowl_team.name from 30 to 50 characters';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE bzowl_team MODIFY name VARCHAR(50) NOT NULL');
    }

    public function down(Schema $schema): void
    {
        // Fails once a team has a name longer than 30 characters.
        $this->addSql('ALTER TABLE bzowl_team MODIFY name VARCHAR(30) NOT NULL');
    }
}
