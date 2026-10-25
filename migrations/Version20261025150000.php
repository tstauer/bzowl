<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Data only, no schema change. Since this release, deactivating a team deletes
 * its open invitations (TeamInvitationCleanupSubscriber). Teams deactivated
 * before that still have theirs; this does the same for them once.
 */
final class Version20261025150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Delete the open invitations of teams that were deactivated before deactivating did so itself';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("DELETE FROM bzowl_team_invitation WHERE status = 'pending' AND team_id IN (SELECT id FROM bzowl_team WHERE is_deactivated = 1)");
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Deleted invitations cannot be restored; nobody could use them anyway.');
    }
}
