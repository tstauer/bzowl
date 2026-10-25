<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The key allowed one invitation per status for a team and player. So a
 * second decline, revoke, or accept for the same team and player failed, and
 * so did inviting a player again after an invitation expired unanswered. The
 * rule worth keeping, one open invitation per team and player, is checked by
 * the invite handler while it holds a lock on the team row.
 */
final class Version20261025184500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Drop the unique key that allowed only one team invitation per status for a team and player';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('DROP INDEX unique_team_user_invitation ON bzowl_team_invitation');
    }

    public function down(Schema $schema): void
    {
        // Fails once a team and player have two invitations with the same status.
        $this->addSql('CREATE UNIQUE INDEX unique_team_user_invitation ON bzowl_team_invitation (team_id, invited_user_id, status)');
    }
}
