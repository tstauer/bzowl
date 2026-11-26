<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Enum\InvitationRefusalEnum;
use App\Enum\PermissionEnum;
use App\Enum\UserStatusEnum;
use App\Service\TeamInvitationGuard;
use PHPUnit\Framework\TestCase;

/**
 * Why an invitation cannot be made. The worker refuses with it, and the
 * inviter's page says the same reason (design/daylight "Invitations: while
 * the invitation is on its way"), so both read it from one place.
 */
final class TeamInvitationGuardTest extends TestCase
{
    public function testADeactivatedTeamIsRefusedBeforeTheInviterLeftIt(): void
    {
        // Deactivating takes every member off the team, the inviter too.
        [$team, $inviter, $player] = self::teamWithCaptainAndPlayer();
        $team->isDeactivated = true;
        $team->members->removeElement($inviter);
        $inviter->team = null;

        self::assertSame(InvitationRefusalEnum::TEAM_DEACTIVATED, (new TeamInvitationGuard())->refusal($team, $player, $inviter));
    }

    public function testAPlayerWhoCanNoLongerLogInIsRefused(): void
    {
        [$team, $inviter, $player] = self::teamWithCaptainAndPlayer();
        $player->status = UserStatusEnum::LOGIN_DISABLED;

        self::assertSame(InvitationRefusalEnum::PLAYER_INACTIVE, (new TeamInvitationGuard())->refusal($team, $player, $inviter));
    }

    public function testAnInviterWhoLeftTheTeamIsRefused(): void
    {
        [$team, $inviter, $player] = self::teamWithCaptainAndPlayer();
        $inviter->team = new TeamEntity(new UserEntity());

        self::assertSame(InvitationRefusalEnum::INVITER_LEFT_TEAM, (new TeamInvitationGuard())->refusal($team, $player, $inviter));
    }

    public function testAMemberWithoutTheRightToInviteIsRefused(): void
    {
        [$team, , $player] = self::teamWithCaptainAndPlayer();
        $member = self::user(3);
        $member->team = $team;
        $team->members->add($member);

        self::assertSame(InvitationRefusalEnum::INVITER_MAY_NOT_INVITE, (new TeamInvitationGuard())->refusal($team, $player, $member));
    }

    public function testAMemberWithTheRightToInviteMayInvite(): void
    {
        [$team, , $player] = self::teamWithCaptainAndPlayer();
        $member = self::user(3);
        $member->setPermissions([PermissionEnum::TEAM_INVITE_CREATE->value]);
        $member->team = $team;
        $team->members->add($member);

        self::assertNull((new TeamInvitationGuard())->refusal($team, $player, $member));
    }

    public function testTheCaptainMayInviteAnActivePlayer(): void
    {
        [$team, $inviter, $player] = self::teamWithCaptainAndPlayer();

        self::assertNull((new TeamInvitationGuard())->refusal($team, $player, $inviter));
    }

    /** @return array{TeamEntity, UserEntity, UserEntity} team, its captain, a teamless active player */
    private static function teamWithCaptainAndPlayer(): array
    {
        $captain = self::user(1);
        $team = new TeamEntity($captain);
        $team->id = 10;
        $team->members->add($captain);
        $captain->team = $team;

        return [$team, $captain, self::user(2)];
    }

    private static function user(int $id): UserEntity
    {
        $user = new UserEntity();
        $user->id = $id;
        $user->status = UserStatusEnum::ACTIVE;

        return $user;
    }
}
