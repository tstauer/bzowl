<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use App\Repository\TeamInvitationRepository;
use App\Security\TeamVoter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

class TeamVoterTest extends TestCase
{
    private function makeToken(?UserEntity $user): TokenInterface
    {
        $token = $this->createStub(TokenInterface::class);
        $token->method('getUser')->willReturn($user);

        return $token;
    }

    private function makeInvitationRepository(bool $hasInvitation = false): TeamInvitationRepository
    {
        $repository = $this->createStub(TeamInvitationRepository::class);
        $repository->method('hasPendingInvitation')->willReturn($hasInvitation);

        return $repository;
    }

    public static function provideViewDecisions(): array
    {
        return [
            'anonymous allowed by config' => [
                null,
                [PermissionEnum::TEAM_VIEW->value],
                VoterInterface::ACCESS_GRANTED,
            ],
            'anonymous denied by config' => [
                null,
                [],
                VoterInterface::ACCESS_DENIED,
            ],
            'user allowed by permission' => [
                new UserEntity()->setPermissions([PermissionEnum::TEAM_VIEW->value]),
                [PermissionEnum::TEAM_VIEW->value],
                VoterInterface::ACCESS_GRANTED,
            ],
            'user denied without permission' => [
                new UserEntity(),
                [PermissionEnum::TEAM_VIEW->value],
                VoterInterface::ACCESS_DENIED,
            ],
        ];
    }

    public static function provideCreateDecisions(): array
    {
        $userWithTeam = new UserEntity();
        $userWithTeam->team = new TeamEntity($userWithTeam);

        return [
            'anonymous denied' => [
                null,
                VoterInterface::ACCESS_DENIED,
            ],
            'user with team denied' => [
                $userWithTeam,
                VoterInterface::ACCESS_DENIED,
            ],
            'user with permission granted' => [
                new UserEntity()->setPermissions([PermissionEnum::TEAM_CREATE->value]),
                VoterInterface::ACCESS_GRANTED,
            ],
            'user without permission denied' => [
                new UserEntity(),
                VoterInterface::ACCESS_DENIED,
            ],
        ];
    }

    public static function provideManageDecisions(): array
    {
        $owner = new UserEntity();
        $owner->id = 10;
        $ownedTeam = new TeamEntity($owner);

        $otherOwner = new UserEntity();
        $otherOwner->id = 20;
        $otherTeam = new TeamEntity($otherOwner);
        $otherOwner->team = $otherTeam;

        $member = new UserEntity();
        $member->id = 30;
        $member->team = $otherTeam;
        $otherTeam->members->add($member);

        // every verified player holds these (BZBB group VERIFIED)
        $managePermissions = [
            PermissionEnum::TEAM_CAPTAIN_EDIT->value,
            PermissionEnum::TEAM_CAPTAIN_DEACTIVATE->value,
            PermissionEnum::TEAM_CAPTAIN_DELETE->value,
        ];
        $userWithPermission = new UserEntity()->setPermissions($managePermissions);

        $ownerWithPermission = new UserEntity()->setPermissions($managePermissions);
        $ownerWithPermission->id = 50;
        $teamOfOwnerWithPermission = new TeamEntity($ownerWithPermission);

        $userWithEditAny = new UserEntity()->setPermissions([PermissionEnum::TEAM_ANY_EDIT->value]);
        $userWithEditAny->id = 60;
        $userWithDeleteAny = new UserEntity()->setPermissions([PermissionEnum::TEAM_ANY_DELETE->value]);
        $userWithDeleteAny->id = 70;
        $userWithDeactivateAny = new UserEntity()->setPermissions([PermissionEnum::TEAM_ANY_DEACTIVATE->value]);
        $userWithDeactivateAny->id = 80;

        $memberWithPermission = new UserEntity()->setPermissions($managePermissions);
        $memberWithPermission->id = 40;
        $memberWithPermission->team = $otherTeam;
        $otherTeam->members->add($memberWithPermission);

        return [
            'admin can delete' => [
                new UserEntity()->setRoles([PermissionEnum::ROLE_ADMIN->value]),
                new TeamEntity(new UserEntity()),
                PermissionEnum::TEAM_CAPTAIN_DELETE->value,
                VoterInterface::ACCESS_GRANTED,
            ],
            'owner without permission cannot deactivate' => [
                $owner,
                $ownedTeam,
                PermissionEnum::TEAM_CAPTAIN_DEACTIVATE->value,
                VoterInterface::ACCESS_DENIED,
            ],
            'owner with permission can edit' => [
                $ownerWithPermission,
                $teamOfOwnerWithPermission,
                PermissionEnum::TEAM_CAPTAIN_EDIT->value,
                VoterInterface::ACCESS_GRANTED,
            ],
            'owner with permission can deactivate' => [
                $ownerWithPermission,
                $teamOfOwnerWithPermission,
                PermissionEnum::TEAM_CAPTAIN_DEACTIVATE->value,
                VoterInterface::ACCESS_GRANTED,
            ],
            'owner with permission can delete' => [
                $ownerWithPermission,
                $teamOfOwnerWithPermission,
                PermissionEnum::TEAM_CAPTAIN_DELETE->value,
                VoterInterface::ACCESS_GRANTED,
            ],
            'non-owner with edit-any permission can edit' => [
                $userWithEditAny,
                $otherTeam,
                PermissionEnum::TEAM_CAPTAIN_EDIT->value,
                VoterInterface::ACCESS_GRANTED,
            ],
            'edit-any permission does not grant delete' => [
                $userWithEditAny,
                $otherTeam,
                PermissionEnum::TEAM_CAPTAIN_DELETE->value,
                VoterInterface::ACCESS_DENIED,
            ],
            'non-owner with delete-any permission can delete' => [
                $userWithDeleteAny,
                $otherTeam,
                PermissionEnum::TEAM_CAPTAIN_DELETE->value,
                VoterInterface::ACCESS_GRANTED,
            ],
            'delete-any permission does not grant deactivate' => [
                $userWithDeleteAny,
                $otherTeam,
                PermissionEnum::TEAM_CAPTAIN_DEACTIVATE->value,
                VoterInterface::ACCESS_DENIED,
            ],
            'non-owner with deactivate-any permission can deactivate' => [
                $userWithDeactivateAny,
                $otherTeam,
                PermissionEnum::TEAM_CAPTAIN_DEACTIVATE->value,
                VoterInterface::ACCESS_GRANTED,
            ],
            'delete-any permission does not grant edit' => [
                $userWithDeleteAny,
                $otherTeam,
                PermissionEnum::TEAM_CAPTAIN_EDIT->value,
                VoterInterface::ACCESS_DENIED,
            ],
            'non-owner without permission denied' => [
                new UserEntity(),
                $otherTeam,
                PermissionEnum::TEAM_CAPTAIN_EDIT->value,
                VoterInterface::ACCESS_DENIED,
            ],
            'non-owner with edit permission denied' => [
                $userWithPermission,
                $otherTeam,
                PermissionEnum::TEAM_CAPTAIN_EDIT->value,
                VoterInterface::ACCESS_DENIED,
            ],
            'non-owner with deactivate permission denied' => [
                $userWithPermission,
                $otherTeam,
                PermissionEnum::TEAM_CAPTAIN_DEACTIVATE->value,
                VoterInterface::ACCESS_DENIED,
            ],
            'non-owner with delete permission denied' => [
                $userWithPermission,
                $otherTeam,
                PermissionEnum::TEAM_CAPTAIN_DELETE->value,
                VoterInterface::ACCESS_DENIED,
            ],
            'team member with permission cannot delete' => [
                $memberWithPermission,
                $otherTeam,
                PermissionEnum::TEAM_CAPTAIN_DELETE->value,
                VoterInterface::ACCESS_DENIED,
            ],
            'team member can view invitations' => [
                $member,
                $otherTeam,
                PermissionEnum::TEAM_INVITATION_VIEW->value,
                VoterInterface::ACCESS_GRANTED,
            ],
            'non-member cannot view invitations' => [
                new UserEntity(),
                $otherTeam,
                PermissionEnum::TEAM_INVITATION_VIEW->value,
                VoterInterface::ACCESS_DENIED,
            ],
            'owner can view invitations' => [
                $otherOwner,
                $otherTeam,
                PermissionEnum::TEAM_INVITATION_VIEW->value,
                VoterInterface::ACCESS_GRANTED,
            ],
        ];
    }

    public static function provideUnhandledAttributeDecisions(): array
    {
        return [
            'permission explicitly denied' => [
                new UserEntity()->setPermissions([PermissionEnum::TEAM_REACTIVATE->value]),
                VoterInterface::ACCESS_DENIED,
            ],
            'permission denied by default' => [
                new UserEntity(),
                VoterInterface::ACCESS_DENIED,
            ],
        ];
    }

    public static function provideJoinDecisions(): array
    {
        $userWithTeam = new UserEntity();
        $userWithTeam->id = 10;
        $userWithTeam->team = new TeamEntity($userWithTeam);

        $userNoTeam = new UserEntity();
        $userNoTeam->id = 15;

        $publicTeam = new TeamEntity(new UserEntity());
        $publicTeam->isPubliclyJoinable = true;

        $privateTeam = new TeamEntity(new UserEntity());
        $privateTeam->isPubliclyJoinable = false;

        $deactivatedTeam = new TeamEntity(new UserEntity());
        $deactivatedTeam->isDeactivated = true;
        $deactivatedTeam->isPubliclyJoinable = true;

        $member = new UserEntity();
        $member->id = 20;
        $teamWithMember = new TeamEntity(new UserEntity());
        $teamWithMember->isPubliclyJoinable = true;
        $teamWithMember->members->add($member);

        return [
            'anonymous denied' => [
                null,
                $publicTeam,
                false,
                VoterInterface::ACCESS_DENIED,
            ],
            'user with team denied' => [
                $userWithTeam,
                $publicTeam,
                false,
                VoterInterface::ACCESS_DENIED,
            ],
            'member of team denied' => [
                $member,
                $teamWithMember,
                false,
                VoterInterface::ACCESS_DENIED,
            ],
            'public team without permission denied' => [
                $userNoTeam,
                $publicTeam,
                false,
                VoterInterface::ACCESS_DENIED,
            ],
            'public team with permission allowed' => [
                (clone $userNoTeam)->setPermissions([PermissionEnum::TEAM_JOIN->value]),
                $publicTeam,
                false,
                VoterInterface::ACCESS_GRANTED,
            ],
            'deactivated team without permission denied' => [
                $userNoTeam,
                $deactivatedTeam,
                false,
                VoterInterface::ACCESS_DENIED,
            ],
            'deactivated team with permission denied' => [
                (clone $userNoTeam)->setPermissions([PermissionEnum::TEAM_JOIN->value]),
                $deactivatedTeam,
                false,
                VoterInterface::ACCESS_DENIED,
            ],
            'private team without invitation and without permission denied' => [
                $userNoTeam,
                $privateTeam,
                false,
                VoterInterface::ACCESS_DENIED,
            ],
            'private team without invitation but with permission denied' => [
                (clone $userNoTeam)->setPermissions([PermissionEnum::TEAM_JOIN->value]),
                $privateTeam,
                false,
                VoterInterface::ACCESS_DENIED,
            ],
            'private team with invitation but without permission denied' => [
                $userNoTeam,
                $privateTeam,
                true,
                VoterInterface::ACCESS_DENIED,
            ],
            'private team with invitation and permission allowed' => [
                (clone $userNoTeam)->setPermissions([PermissionEnum::TEAM_JOIN->value]),
                $privateTeam,
                true,
                VoterInterface::ACCESS_GRANTED,
            ],
        ];
    }

    public static function provideLeaveDecisions(): array
    {
        $owner = new UserEntity();
        $owner->id = 10;
        $ownedTeam = new TeamEntity($owner);
        $ownedTeam->members->add($owner);

        $member = new UserEntity();
        $member->id = 20;
        $teamWithMember = new TeamEntity(new UserEntity());
        $teamWithMember->members->add($member);

        $nonMember = new UserEntity();
        $nonMember->id = 30;

        // As TeamService::deactivateTeam leaves it: no captain. A player can
        // still end up on it, and must be able to get out again.
        $deactivatedTeam = new TeamEntity(new UserEntity());
        $deactivatedTeam->isDeactivated = true;
        $deactivatedTeam->owner = null;
        $deactivatedTeam->members->add($member);

        // Older data: a deactivated team that kept its captain.
        $staleCaptain = new UserEntity();
        $staleCaptain->id = 60;
        $deactivatedTeamWithCaptain = new TeamEntity($staleCaptain);
        $deactivatedTeamWithCaptain->isDeactivated = true;
        $deactivatedTeamWithCaptain->members->add($staleCaptain);

        $adminOwner = new UserEntity();
        $adminOwner->id = 40;
        $adminOwner->setRoles([PermissionEnum::ROLE_ADMIN->value]);
        $adminOwnedTeam = new TeamEntity($adminOwner);
        $adminOwnedTeam->members->add($adminOwner);

        $adminMember = new UserEntity();
        $adminMember->id = 50;
        $adminMember->setRoles([PermissionEnum::ROLE_ADMIN->value]);
        $teamWithAdminMember = new TeamEntity(new UserEntity());
        $teamWithAdminMember->members->add($adminMember);

        return [
            'anonymous denied' => [
                null,
                $teamWithMember,
                VoterInterface::ACCESS_DENIED,
            ],
            'owner denied' => [
                $owner,
                $ownedTeam,
                VoterInterface::ACCESS_DENIED,
            ],
            'non-member denied' => [
                $nonMember,
                $teamWithMember,
                VoterInterface::ACCESS_DENIED,
            ],
            'member of a deactivated team allowed' => [
                $member,
                $deactivatedTeam,
                VoterInterface::ACCESS_GRANTED,
            ],
            'captain of a deactivated team allowed' => [
                $staleCaptain,
                $deactivatedTeamWithCaptain,
                VoterInterface::ACCESS_GRANTED,
            ],
            'non-member of a deactivated team denied' => [
                $nonMember,
                $deactivatedTeam,
                VoterInterface::ACCESS_DENIED,
            ],
            'member allowed' => [
                $member,
                $teamWithMember,
                VoterInterface::ACCESS_GRANTED,
            ],
            'admin owner denied' => [
                $adminOwner,
                $adminOwnedTeam,
                VoterInterface::ACCESS_DENIED,
            ],
            'admin non-member denied' => [
                $adminMember,
                $teamWithMember,
                VoterInterface::ACCESS_DENIED,
            ],
            'admin member allowed' => [
                $adminMember,
                $teamWithAdminMember,
                VoterInterface::ACCESS_GRANTED,
            ],
        ];
    }

    public static function provideInviteDecisions(): array
    {
        $owner = new UserEntity();
        $owner->id = 10;
        $ownedTeam = new TeamEntity($owner);

        $member = new UserEntity();
        $member->id = 20;
        $teamWithMember = new TeamEntity($owner);
        $teamWithMember->members->add($member);

        $memberWithCreatePermission = new UserEntity();
        $memberWithCreatePermission->id = 30;
        $memberWithCreatePermission->setPermissions([PermissionEnum::TEAM_INVITE_CREATE->value]);
        $teamWithCreatePermission = new TeamEntity($owner);
        $teamWithCreatePermission->members->add($memberWithCreatePermission);

        $memberWithRevokePermission = new UserEntity();
        $memberWithRevokePermission->id = 40;
        $memberWithRevokePermission->setPermissions([PermissionEnum::TEAM_INVITATION_REVOKE->value]);
        $teamWithRevokePermission = new TeamEntity($owner);
        $teamWithRevokePermission->members->add($memberWithRevokePermission);

        $nonMember = new UserEntity();
        $nonMember->id = 50;

        // A deactivated team invites nobody: whoever is still on it (older
        // data or a join in the moment of deactivating) can only leave.
        $staleCaptain = new UserEntity();
        $staleCaptain->id = 60;
        $deactivatedTeam = new TeamEntity($staleCaptain);
        $deactivatedTeam->isDeactivated = true;
        $deactivatedTeam->members->add($staleCaptain);
        $deactivatedTeam->members->add($memberWithCreatePermission);

        return [
            'captain of a deactivated team cannot create invitations' => [
                $staleCaptain,
                $deactivatedTeam,
                PermissionEnum::TEAM_INVITE_CREATE->value,
                VoterInterface::ACCESS_DENIED,
            ],
            'member of a deactivated team cannot create invitations' => [
                $memberWithCreatePermission,
                $deactivatedTeam,
                PermissionEnum::TEAM_INVITE_CREATE->value,
                VoterInterface::ACCESS_DENIED,
            ],
            'owner can create invitations' => [
                $owner,
                $ownedTeam,
                PermissionEnum::TEAM_INVITE_CREATE->value,
                VoterInterface::ACCESS_GRANTED,
            ],
            'owner can view invitations' => [
                $owner,
                $ownedTeam,
                PermissionEnum::TEAM_INVITATION_VIEW->value,
                VoterInterface::ACCESS_GRANTED,
            ],
            'owner can revoke invitations' => [
                $owner,
                $ownedTeam,
                PermissionEnum::TEAM_INVITATION_REVOKE->value,
                VoterInterface::ACCESS_GRANTED,
            ],
            'member can view invitations' => [
                $member,
                $teamWithMember,
                PermissionEnum::TEAM_INVITATION_VIEW->value,
                VoterInterface::ACCESS_GRANTED,
            ],
            'member without permission cannot create invitations' => [
                $member,
                $teamWithMember,
                PermissionEnum::TEAM_INVITE_CREATE->value,
                VoterInterface::ACCESS_DENIED,
            ],
            'member without permission cannot revoke invitations' => [
                $member,
                $teamWithMember,
                PermissionEnum::TEAM_INVITATION_REVOKE->value,
                VoterInterface::ACCESS_DENIED,
            ],
            'member with create permission can create invitations' => [
                $memberWithCreatePermission,
                $teamWithCreatePermission,
                PermissionEnum::TEAM_INVITE_CREATE->value,
                VoterInterface::ACCESS_GRANTED,
            ],
            'member with revoke permission can revoke invitations' => [
                $memberWithRevokePermission,
                $teamWithRevokePermission,
                PermissionEnum::TEAM_INVITATION_REVOKE->value,
                VoterInterface::ACCESS_GRANTED,
            ],
            'non-member cannot view invitations' => [
                $nonMember,
                $teamWithMember,
                PermissionEnum::TEAM_INVITATION_VIEW->value,
                VoterInterface::ACCESS_DENIED,
            ],
            'non-member cannot create invitations' => [
                $nonMember,
                $teamWithMember,
                PermissionEnum::TEAM_INVITE_CREATE->value,
                VoterInterface::ACCESS_DENIED,
            ],
            'non-member cannot revoke invitations' => [
                $nonMember,
                $teamWithMember,
                PermissionEnum::TEAM_INVITATION_REVOKE->value,
                VoterInterface::ACCESS_DENIED,
            ],
        ];
    }

    public static function provideRemoveMemberDecisions(): array
    {
        $captain = new UserEntity();
        $captain->id = 10;
        $team = new TeamEntity($captain);
        $team->members->add($captain);

        $member = new UserEntity();
        $member->id = 20;
        $team->members->add($member);

        // the permission string alone does not make a member a captain
        $memberWithPermission = new UserEntity();
        $memberWithPermission->id = 30;
        $memberWithPermission->setPermissions([PermissionEnum::TEAM_CAPTAIN_REMOVE_MEMBER->value]);
        $team->members->add($memberWithPermission);

        $nonMember = new UserEntity();
        $nonMember->id = 40;

        $otherCaptain = new UserEntity();
        $otherCaptain->id = 50;
        $otherTeam = new TeamEntity($otherCaptain);
        $otherTeam->members->add($otherCaptain);

        $deactivatedCaptain = new UserEntity();
        $deactivatedCaptain->id = 60;
        $deactivatedTeam = new TeamEntity($deactivatedCaptain);
        $deactivatedTeam->members->add($deactivatedCaptain);
        $deactivatedTeam->isDeactivated = true;

        $admin = new UserEntity();
        $admin->id = 70;
        $admin->setRoles([PermissionEnum::ROLE_ADMIN->value]);

        return [
            'anonymous denied' => [null, $team, VoterInterface::ACCESS_DENIED],
            'captain granted' => [$captain, $team, VoterInterface::ACCESS_GRANTED],
            'member denied' => [$member, $team, VoterInterface::ACCESS_DENIED],
            'member with permission denied' => [$memberWithPermission, $team, VoterInterface::ACCESS_DENIED],
            'non-member denied' => [$nonMember, $team, VoterInterface::ACCESS_DENIED],
            'captain of another team denied' => [$otherCaptain, $team, VoterInterface::ACCESS_DENIED],
            'captain of deactivated team denied' => [$deactivatedCaptain, $deactivatedTeam, VoterInterface::ACCESS_DENIED],
            'admin granted' => [$admin, $team, VoterInterface::ACCESS_GRANTED],
        ];
    }

    public function testVoteAbstainsWhenSubjectIsNotTeam(): void
    {
        $voter = new TeamVoter([PermissionEnum::TEAM_VIEW->value], $this->makeInvitationRepository());
        $token = $this->makeToken(new UserEntity());

        $result = $voter->vote($token, new stdClass(), [PermissionEnum::TEAM_VIEW->value]);

        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $result);
    }

    #[DataProvider('provideViewDecisions')]
    public function testViewDecisions(?UserEntity $user, array $anonPermissions, int $expected): void
    {
        $voter = new TeamVoter($anonPermissions, $this->makeInvitationRepository());
        $token = $this->makeToken($user);
        $team = new TeamEntity(new UserEntity());

        $result = $voter->vote($token, $team, [PermissionEnum::TEAM_VIEW->value]);

        $this->assertSame($expected, $result);
    }

    #[DataProvider('provideCreateDecisions')]
    public function testCreateDecisions(?UserEntity $user, int $expected): void
    {
        $voter = new TeamVoter([], $this->makeInvitationRepository());
        $token = $this->makeToken($user);
        $team = new TeamEntity(new UserEntity());

        $result = $voter->vote($token, $team, [PermissionEnum::TEAM_CREATE->value]);

        $this->assertSame($expected, $result);
    }

    #[DataProvider('provideManageDecisions')]
    public function testManageDecisions(UserEntity $user, TeamEntity $team, string $attribute, int $expected): void
    {
        $voter = new TeamVoter([], $this->makeInvitationRepository());
        $token = $this->makeToken($user);

        $result = $voter->vote($token, $team, [$attribute]);

        $this->assertSame($expected, $result);
    }

    #[DataProvider('provideUnhandledAttributeDecisions')]
    public function testUnhandledAttributeDecisions(UserEntity $user, int $expected): void
    {
        $voter = new TeamVoter([], $this->makeInvitationRepository());
        $token = $this->makeToken($user);
        $team = new TeamEntity(new UserEntity());

        $result = $voter->vote($token, $team, [PermissionEnum::TEAM_REACTIVATE->value]);

        $this->assertSame($expected, $result);
    }

    #[DataProvider('provideJoinDecisions')]
    public function testJoinDecisions(?UserEntity $user, TeamEntity $team, bool $hasInvitation, int $expected): void
    {
        $voter = new TeamVoter([], $this->makeInvitationRepository($hasInvitation));
        $token = $this->makeToken($user);

        $result = $voter->vote($token, $team, [PermissionEnum::TEAM_JOIN->value]);

        $this->assertSame($expected, $result);
    }

    #[DataProvider('provideLeaveDecisions')]
    public function testLeaveDecisions(?UserEntity $user, TeamEntity $team, int $expected): void
    {
        $voter = new TeamVoter([], $this->makeInvitationRepository());
        $token = $this->makeToken($user);

        $result = $voter->vote($token, $team, [PermissionEnum::TEAM_LEAVE->value]);

        $this->assertSame($expected, $result);
    }

    #[DataProvider('provideRemoveMemberDecisions')]
    public function testRemoveMemberDecisions(?UserEntity $user, TeamEntity $team, int $expected): void
    {
        $voter = new TeamVoter([], $this->makeInvitationRepository());
        $token = $this->makeToken($user);

        $result = $voter->vote($token, $team, [PermissionEnum::TEAM_CAPTAIN_REMOVE_MEMBER->value]);

        $this->assertSame($expected, $result);
    }

    #[DataProvider('provideInviteDecisions')]
    public function testInviteDecisions(UserEntity $user, TeamEntity $team, string $attribute, int $expected): void
    {
        $voter = new TeamVoter([], $this->makeInvitationRepository());
        $token = $this->makeToken($user);

        $result = $voter->vote($token, $team, [$attribute]);

        $this->assertSame($expected, $result);
    }

    public function testDenyExplainsTheReason(): void
    {
        $voter = new TeamVoter([], $this->makeInvitationRepository());
        $token = $this->makeToken(null);
        $vote = new Vote();

        $result = $voter->vote($token, new TeamEntity(new UserEntity()), [PermissionEnum::TEAM_JOIN->value], $vote);

        $this->assertSame(VoterInterface::ACCESS_DENIED, $result);
        $this->assertSame(['The user is not logged in.'], $vote->reasons);
    }
}
