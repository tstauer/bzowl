<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261226170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'A side of a match may have no league team, only a color';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE bzowl_match_result MODIFY team_id INT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // Requiring a team again would need one for each of these results, or
        // delete them. Neither can be guessed here.
        $withoutTeam = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM bzowl_match_result WHERE team_id IS NULL');
        $this->abortIf($withoutTeam > 0, sprintf('%d match results have no team. Give each one a team, or delete its match, before going back.', $withoutTeam));

        $this->addSql('ALTER TABLE bzowl_match_result MODIFY team_id INT NOT NULL');
    }
}
