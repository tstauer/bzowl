<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Entity\TeamEntity;
use App\Entity\TeamInvitationEntity;
use App\Entity\UserEntity;
use App\Enum\InvitationStatusEnum;
use App\Enum\PermissionEnum;
use App\Security\TeamInvitationVoter;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

class TeamInvitationVoterTest extends TestCase
{
    private function makeToken(?UserEntity $user): TokenInterface
    {
        $token = $this->createStub(TokenInterface::class);
        $token->method('getUser')->willReturn($user);

        return $token;
    }

    private static function makePendingInvitation(UserEntity $invitedUser, TeamEntity $team): TeamInvitationEntity
    {
        $invitation = new TeamInvitationEntity();
        $invitation->invitedUser = $invitedUser;
        $invitation->team = $team;
        $invitation->inviter = $team->owner ?? new UserEntity();

        return $invitation;
    }

    private static function makeExpiredInvitation(UserEntity $invitedUser, TeamEntity $team): TeamInvitationEntity
    {
        $invitation = new TeamInvitationEntity();
        $invitation->invitedUser = $invitedUser;
        $invitation->team = $team;
        $invitation->inviter = $team->owner ?? new UserEntity();
        $invitation->expiresAt = new DateTimeImmutable('-1 day');

        return $invitation;
    }

    private static function makeRespondedInvitation(UserEntity $invitedUser, TeamEntity $team): TeamInvitationEntity
    {
        $invitation = new TeamInvitationEntity();
        $invitation->invitedUser = $invitedUser;
        $invitation->team = $team;
        $invitation->inviter = $team->owner ?? new UserEntity();
        $invitation->status = InvitationStatusEnum::ACCEPTED;

        return $invitation;
    }

    public function testVoteAbstainsWhenSubjectIsNotInvitation(): void
    {
        $voter = new TeamInvitationVoter();
        $token = $this->makeToken(new UserEntity());

        $result = $voter->vote($token, new stdClass(), [PermissionEnum::TEAM_INVITATION_ACCEPT->value]);

        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $result);
    }

    public function testVoteAbstainsForUnsupportedAttribute(): void
    {
        $voter = new TeamInvitationVoter();
        $token = $this->makeToken(new UserEntity());
        $invitation = self::makePendingInvitation(new UserEntity(), new TeamEntity(new UserEntity()));

        $result = $voter->vote($token, $invitation, [PermissionEnum::TEAM_VIEW->value]);

        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $result);
    }

    public static function provideAcceptDeclineDecisions(): array
    {
        $invitedUser = new UserEntity();
        $invitedUser->id = 10;

        $otherUser = new UserEntity();
        $otherUser->id = 20;

        $admin = new UserEntity();
        $admin->id = 30;
        $admin->setRoles([PermissionEnum::ROLE_ADMIN->value]);

        $team = new TeamEntity(new UserEntity());

        // Its open invitations are deleted on deactivation; one that is left
        // over (older data, a failed cleanup) must not lead onto the team.
        $deactivatedTeam = new TeamEntity(new UserEntity());
        $deactivatedTeam->isDeactivated = true;
        $deactivatedTeam->owner = null;

        return [
            'anonymous denied' => [
                null,
                self::makePendingInvitation($invitedUser, $team),
                VoterInterface::ACCESS_DENIED,
            ],
            'invited user denied for an invitation of a deactivated team' => [
                $invitedUser,
                self::makePendingInvitation($invitedUser, $deactivatedTeam),
                VoterInterface::ACCESS_DENIED,
            ],
            'invited user can accept pending invitation' => [
                $invitedUser,
                self::makePendingInvitation($invitedUser, $team),
                VoterInterface::ACCESS_GRANTED,
            ],
            'other user denied' => [
                $otherUser,
                self::makePendingInvitation($invitedUser, $team),
                VoterInterface::ACCESS_DENIED,
            ],
            'invited user denied for expired invitation' => [
                $invitedUser,
                self::makeExpiredInvitation($invitedUser, $team),
                VoterInterface::ACCESS_DENIED,
            ],
            'invited user denied for responded invitation' => [
                $invitedUser,
                self::makeRespondedInvitation($invitedUser, $team),
                VoterInterface::ACCESS_DENIED,
            ],
            // Answering is the invited player's own choice, so being an admin
            // does not let anyone answer for them.
            'admin denied for an invitation to someone else' => [
                $admin,
                self::makePendingInvitation($invitedUser, $team),
                VoterInterface::ACCESS_DENIED,
            ],
            'admin can answer an invitation to themselves' => [
                $admin,
                self::makePendingInvitation($admin, $team),
                VoterInterface::ACCESS_GRANTED,
            ],
        ];
    }

    /**
     * Anyone may be invited, but a player can be on one team only: they can
     * turn the invitation down at once, and accept it once they left their team.
     */
    public function testAPlayerOnAnotherTeamCanDeclineButNotAccept(): void
    {
        $player = new UserEntity();
        $player->id = 10;
        $player->team = new TeamEntity(new UserEntity());
        $invitation = self::makePendingInvitation($player, new TeamEntity(new UserEntity()));
        $voter = new TeamInvitationVoter();
        $vote = new Vote();

        $accept = $voter->vote($this->makeToken($player), $invitation, [PermissionEnum::TEAM_INVITATION_ACCEPT->value], $vote);
        $decline = $voter->vote($this->makeToken($player), $invitation, [PermissionEnum::TEAM_INVITATION_DECLINE->value]);

        $this->assertSame(VoterInterface::ACCESS_DENIED, $accept);
        $this->assertSame(['The player is on a team and has to leave it before accepting.'], $vote->reasons);
        $this->assertSame(VoterInterface::ACCESS_GRANTED, $decline);
    }

    public function testAnAdminOnATeamCannotAcceptEither(): void
    {
        $admin = new UserEntity();
        $admin->id = 30;
        $admin->setRoles([PermissionEnum::ROLE_ADMIN->value]);
        $admin->team = new TeamEntity(new UserEntity());
        $invitation = self::makePendingInvitation($admin, new TeamEntity(new UserEntity()));

        $result = (new TeamInvitationVoter())->vote($this->makeToken($admin), $invitation, [PermissionEnum::TEAM_INVITATION_ACCEPT->value]);

        $this->assertSame(VoterInterface::ACCESS_DENIED, $result);
    }

    #[DataProvider('provideAcceptDeclineDecisions')]
    public function testAcceptDecisions(?UserEntity $user, TeamInvitationEntity $invitation, int $expected): void
    {
        $voter = new TeamInvitationVoter();
        $token = $this->makeToken($user);

        $result = $voter->vote($token, $invitation, [PermissionEnum::TEAM_INVITATION_ACCEPT->value]);

        $this->assertSame($expected, $result);
    }

    #[DataProvider('provideAcceptDeclineDecisions')]
    public function testDeclineDecisions(?UserEntity $user, TeamInvitationEntity $invitation, int $expected): void
    {
        $voter = new TeamInvitationVoter();
        $token = $this->makeToken($user);

        $result = $voter->vote($token, $invitation, [PermissionEnum::TEAM_INVITATION_DECLINE->value]);

        $this->assertSame($expected, $result);
    }

    public static function provideRevokeDecisions(): array
    {
        $invitedUser = new UserEntity();
        $invitedUser->id = 10;

        $owner = new UserEntity();
        $owner->id = 20;
        $team = new TeamEntity($owner);
        $team->members->add($owner);

        $member = new UserEntity();
        $member->id = 30;
        $team->members->add($member);

        $memberWithPermission = new UserEntity();
        $memberWithPermission->id = 40;
        $memberWithPermission->setPermissions([PermissionEnum::TEAM_INVITATION_REVOKE->value]);
        $team->members->add($memberWithPermission);

        $nonMember = new UserEntity();
        $nonMember->id = 50;

        $admin = new UserEntity();
        $admin->id = 60;
        $admin->setRoles([PermissionEnum::ROLE_ADMIN->value]);

        return [
            'anonymous denied' => [
                null,
                self::makePendingInvitation($invitedUser, $team),
                VoterInterface::ACCESS_DENIED,
            ],
            'team owner can revoke' => [
                $owner,
                self::makePendingInvitation($invitedUser, $team),
                VoterInterface::ACCESS_GRANTED,
            ],
            'team member without permission denied' => [
                $member,
                self::makePendingInvitation($invitedUser, $team),
                VoterInterface::ACCESS_DENIED,
            ],
            // Only the captain or an admin (design/daylight README "Player page:
            // last seen, time zone, joined, invite"), whatever the member's permissions.
            'team member with the permission denied too' => [
                $memberWithPermission,
                self::makePendingInvitation($invitedUser, $team),
                VoterInterface::ACCESS_DENIED,
            ],
            'non-member denied' => [
                $nonMember,
                self::makePendingInvitation($invitedUser, $team),
                VoterInterface::ACCESS_DENIED,
            ],
            'owner denied for expired invitation' => [
                $owner,
                self::makeExpiredInvitation($invitedUser, $team),
                VoterInterface::ACCESS_DENIED,
            ],
            'owner denied for responded invitation' => [
                $owner,
                self::makeRespondedInvitation($invitedUser, $team),
                VoterInterface::ACCESS_DENIED,
            ],
            'admin can revoke any invitation' => [
                $admin,
                self::makePendingInvitation($invitedUser, $team),
                VoterInterface::ACCESS_GRANTED,
            ],
        ];
    }

    #[DataProvider('provideRevokeDecisions')]
    public function testRevokeDecisions(?UserEntity $user, TeamInvitationEntity $invitation, int $expected): void
    {
        $voter = new TeamInvitationVoter();
        $token = $this->makeToken($user);

        $result = $voter->vote($token, $invitation, [PermissionEnum::TEAM_INVITATION_REVOKE->value]);

        $this->assertSame($expected, $result);
    }

    public function testDenyExplainsTheReason(): void
    {
        $invitedUser = new UserEntity();
        $invitedUser->id = 1;
        $otherUser = new UserEntity();
        $otherUser->id = 2;

        $voter = new TeamInvitationVoter();
        $token = $this->makeToken($otherUser);
        $vote = new Vote();

        $result = $voter->vote(
            $token,
            self::makePendingInvitation($invitedUser, new TeamEntity(new UserEntity())),
            [PermissionEnum::TEAM_INVITATION_ACCEPT->value],
            $vote
        );

        $this->assertSame(VoterInterface::ACCESS_DENIED, $result);
        $this->assertSame(['Only the invited user can respond to this invitation.'], $vote->reasons);
    }
}
