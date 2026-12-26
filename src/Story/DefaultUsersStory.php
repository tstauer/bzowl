<?php

declare(strict_types=1);

namespace App\Story;

use App\Enum\PermissionEnum;
use App\Factory\UserEntityFactory;
use Zenstruck\Foundry\Story;

final class DefaultUsersStory extends Story
{
    public function build(): void
    {
        // 1. Create an admin user with a known password for manual testing.
        // Real admins get their roles AND permissions from the GU-LEAGUE.ADMINS
        // group ($groupConfiguration, config/services.yaml): ROLE_ADMIN alone
        // only unlocks the voters' admin bypass, while view checks still ask
        // for the permission itself. Pinned here like the E2E personas below.
        UserEntityFactory::createOne([
            'username' => 'admin1',
            'password' => 'admin',
            'roles' => [PermissionEnum::ROLE_USER->value, PermissionEnum::ROLE_ADMIN->value],
            'permissions' => [
                PermissionEnum::NEWS_ADD->value,
                PermissionEnum::SERVER_ADD->value,
                PermissionEnum::SERVER_DELETE->value,
                PermissionEnum::SERVER_EDIT->value,
                PermissionEnum::SERVER_VIEW->value,
                PermissionEnum::MATCH_VIEW->value,
                PermissionEnum::SEASON_VIEW->value,
                PermissionEnum::MATCH_CREATE->value,
                PermissionEnum::MATCH_EDIT->value,
                PermissionEnum::MATCH_DELETE->value,
                PermissionEnum::MESSAGE_VIEW->value,
                PermissionEnum::MESSAGE_CREATE->value,
                PermissionEnum::MESSAGE_DELETE->value,
                PermissionEnum::TEAM_VIEW->value,
                PermissionEnum::TEAM_CREATE->value,
                PermissionEnum::TEAM_CAPTAIN_EDIT->value,
                PermissionEnum::TEAM_JOIN->value,
                PermissionEnum::TEAM_LEAVE->value,
                PermissionEnum::TEAM_CAPTAIN_DEACTIVATE->value,
                PermissionEnum::TEAM_CAPTAIN_DELETE->value,
                PermissionEnum::TEAM_ANY_EDIT->value,
                PermissionEnum::TEAM_ANY_DEACTIVATE->value,
                PermissionEnum::TEAM_ANY_DELETE->value,
                PermissionEnum::TEAM_REACTIVATE->value,
                PermissionEnum::TEAM_INVITATION_VIEW->value,
                PermissionEnum::TEAM_INVITE_CREATE->value,
                PermissionEnum::TEAM_INVITATION_REVOKE->value,
                PermissionEnum::USER_VIEW->value,
                PermissionEnum::USER_EDIT->value,
                PermissionEnum::USER_DELETE->value,
                PermissionEnum::USER_DISABLE->value,
                PermissionEnum::USER_ENABLE->value,
                PermissionEnum::USER_ADMIN_COMMENTS->value,
                PermissionEnum::USER_BAN->value,
            ],
        ]);

        // 2. Create a standard test user with a known password
        UserEntityFactory::createOne([
            'username' => 'testuser',
            'password' => 'test',
        ]);

        // 3. Create 'ts' test user with a known password
        UserEntityFactory::createOne([
            'bzbbId' => '1194',
            'username' => 'ts',
            'password' => 'test',
        ]);

        // E2E personas for the test-only login (/login/test/{username}): the
        // Playwright suite logs in as these users to exercise the
        // permission-gated GUI areas. The permission lists deliberately pin
        // what each persona can do instead of deriving them from
        // $groupConfiguration (config/services.yaml): E2E specs must stay
        // stable when the BZBB group mapping is re-tuned.
        self::createPersona('referee1', [PermissionEnum::ROLE_USER->value, PermissionEnum::ROLE_REFEREE->value], [
            PermissionEnum::SERVER_VIEW->value,
            PermissionEnum::MATCH_VIEW->value,
            PermissionEnum::SEASON_VIEW->value,
            PermissionEnum::MATCH_CREATE->value,
            PermissionEnum::MATCH_EDIT->value,
            PermissionEnum::MESSAGE_VIEW->value,
            PermissionEnum::MESSAGE_CREATE->value,
            PermissionEnum::MESSAGE_DELETE->value,
            PermissionEnum::TEAM_VIEW->value,
            PermissionEnum::TEAM_CREATE->value,
            PermissionEnum::TEAM_CAPTAIN_EDIT->value,
            PermissionEnum::TEAM_JOIN->value,
            PermissionEnum::TEAM_LEAVE->value,
            PermissionEnum::TEAM_CAPTAIN_DEACTIVATE->value,
            PermissionEnum::TEAM_CAPTAIN_DELETE->value,
            PermissionEnum::TEAM_INVITATION_VIEW->value,
            PermissionEnum::TEAM_INVITE_CREATE->value,
            PermissionEnum::TEAM_INVITATION_REVOKE->value,
            PermissionEnum::USER_VIEW->value,
            PermissionEnum::USER_EDIT->value,
            PermissionEnum::USER_DELETE->value,
        ]);

        self::createPersona('player1', [PermissionEnum::ROLE_USER->value, PermissionEnum::ROLE_VERIFIED->value], [
            PermissionEnum::SERVER_VIEW->value,
            PermissionEnum::MATCH_VIEW->value,
            PermissionEnum::SEASON_VIEW->value,
            PermissionEnum::MESSAGE_VIEW->value,
            PermissionEnum::MESSAGE_CREATE->value,
            PermissionEnum::MESSAGE_DELETE->value,
            PermissionEnum::TEAM_VIEW->value,
            PermissionEnum::TEAM_CREATE->value,
            PermissionEnum::TEAM_JOIN->value,
            PermissionEnum::TEAM_LEAVE->value,
            PermissionEnum::TEAM_INVITATION_VIEW->value,
            PermissionEnum::TEAM_INVITE_CREATE->value,
            PermissionEnum::TEAM_INVITATION_REVOKE->value,
            PermissionEnum::USER_VIEW->value,
            PermissionEnum::USER_EDIT->value,
        ]);

        // Teamless verified player dedicated to specs that MUTATE shared dev
        // state (team create/delete). The suite runs parallel workers against
        // the persistent dev database, so a mutating spec must not race other
        // specs through the same persona: while this user briefly owns a team,
        // team-creation 403s and message lists hit stale team references.
        // Every other persona stays mutation-free.
        self::createPersona('teamleader1', [PermissionEnum::ROLE_USER->value, PermissionEnum::ROLE_VERIFIED->value], [
            PermissionEnum::SERVER_VIEW->value,
            PermissionEnum::MATCH_VIEW->value,
            PermissionEnum::SEASON_VIEW->value,
            PermissionEnum::MESSAGE_VIEW->value,
            PermissionEnum::TEAM_VIEW->value,
            PermissionEnum::TEAM_CREATE->value,
            PermissionEnum::TEAM_CAPTAIN_EDIT->value,
            PermissionEnum::TEAM_JOIN->value,
            PermissionEnum::TEAM_LEAVE->value,
            PermissionEnum::TEAM_CAPTAIN_DEACTIVATE->value,
            PermissionEnum::TEAM_CAPTAIN_DELETE->value,
            PermissionEnum::USER_VIEW->value,
        ]);

        // Second verified player so message flows have a real sender/recipient
        // pair; both roles mirror the 'player1' persona.
        self::createPersona('player2', [PermissionEnum::ROLE_USER->value, PermissionEnum::ROLE_VERIFIED->value], [
            PermissionEnum::SERVER_VIEW->value,
            PermissionEnum::MATCH_VIEW->value,
            PermissionEnum::SEASON_VIEW->value,
            PermissionEnum::MESSAGE_VIEW->value,
            PermissionEnum::MESSAGE_CREATE->value,
            PermissionEnum::MESSAGE_DELETE->value,
            PermissionEnum::TEAM_VIEW->value,
            PermissionEnum::TEAM_CREATE->value,
            PermissionEnum::TEAM_JOIN->value,
            PermissionEnum::TEAM_LEAVE->value,
            PermissionEnum::TEAM_INVITATION_VIEW->value,
            PermissionEnum::TEAM_INVITE_CREATE->value,
            PermissionEnum::TEAM_INVITATION_REVOKE->value,
            PermissionEnum::USER_VIEW->value,
            PermissionEnum::USER_EDIT->value,
        ]);

        // Receives the messages of tests/e2e/header_inbox.spec.ts, which checks
        // exact unread counts while other specs read player1's messages in
        // parallel. No other spec may log in as inbox1 or write to it.
        self::createPersona('inbox1', [PermissionEnum::ROLE_USER->value, PermissionEnum::ROLE_VERIFIED->value], [
            PermissionEnum::MESSAGE_VIEW->value,
        ]);

        // Has a fixed inbox for looking at the message pages: one message read,
        // one unread (DemoDataStory). A spec looks at the list and opens the
        // read message only, so the other one stays unread for the next run.
        // No spec may write to reader1 or open its unread message.
        self::createPersona('reader1', [PermissionEnum::ROLE_USER->value, PermissionEnum::ROLE_VERIFIED->value], [
            PermissionEnum::MESSAGE_VIEW->value,
        ]);

        // Owns "Captain Team" (DemoDataStory), so the home page's "Your team"
        // has a team to show and mark (tests/e2e/home.spec.ts). Read-only,
        // like player1 otherwise.
        self::createTeamOwnerPersona('captain1');

        // For looking at "Your team" and the team page by eye, under names that
        // survive every fixture reload: viewer1 owns "Active Team1" with a
        // full history, viewer2 "Active Team2" with one rated match
        // (DemoDataStory). No spec may change their data.
        // One fixed zone, so their dates read the same after every reload.
        self::createTeamOwnerPersona('viewer1', 'Europe/Berlin');
        self::createTeamOwnerPersona('viewer2', 'Europe/Berlin');

        // Invited by Captain Team (DemoDataStory), to look at the invitation
        // on the team page: invited1 is on no team and may accept, invited2
        // captains a team and is told the way off it first. Read-only, so the
        // invitations stay open; no spec may answer them.
        foreach (['invited1', 'invited2'] as $username) {
            self::createPersona($username, [PermissionEnum::ROLE_USER->value, PermissionEnum::ROLE_VERIFIED->value], [
                PermissionEnum::SERVER_VIEW->value,
                PermissionEnum::MATCH_VIEW->value,
                PermissionEnum::SEASON_VIEW->value,
                PermissionEnum::MESSAGE_VIEW->value,
                PermissionEnum::TEAM_VIEW->value,
                PermissionEnum::TEAM_LEAVE->value,
                PermissionEnum::TEAM_INVITATION_VIEW->value,
                PermissionEnum::USER_VIEW->value,
            ], 'Europe/Berlin');
        }
    }

    /** Read-only, so their team's pages look the same on every visit. */
    private static function createTeamOwnerPersona(string $username, ?string $timezone = null): void
    {
        self::createPersona($username, [PermissionEnum::ROLE_USER->value, PermissionEnum::ROLE_VERIFIED->value], [
            PermissionEnum::SERVER_VIEW->value,
            PermissionEnum::MATCH_VIEW->value,
            PermissionEnum::SEASON_VIEW->value,
            PermissionEnum::MESSAGE_VIEW->value,
            PermissionEnum::TEAM_VIEW->value,
            PermissionEnum::USER_VIEW->value,
        ], $timezone);
    }

    /**
     * Persona users are fixture data for the E2E suite, not login accounts: the
     * test login path authenticates by username, so no password is stored —
     * mirroring real BZBB users whose credentials live externally.
     *
     * @param list<string> $roles
     * @param list<string> $permissions
     */
    private static function createPersona(string $username, array $roles, array $permissions, ?string $timezone = null): void
    {
        UserEntityFactory::createOne([
            'username' => $username,
            'password' => null,
            'roles' => $roles,
            'permissions' => $permissions,
            ...($timezone === null ? [] : ['timezone' => $timezone]),
        ]);
    }
}
