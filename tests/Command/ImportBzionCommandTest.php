<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Entity\MapAliasEntity;
use App\Entity\MatchEntity;
use App\Entity\MatchResultEntity;
use App\Entity\MessageEntity;
use App\Entity\NewsEntity;
use App\Entity\ServerEntity;
use App\Entity\TeamEntity;
use App\Entity\UserBanEntity;
use App\Entity\UserEntity;
use App\Enum\MatchTypeEnum;
use App\Enum\PermissionEnum;
use App\Enum\UserStatusEnum;
use App\Repository\MessageRecipientRepository;
use App\Service\MatchReportService;
use App\Service\MessageService;
use App\Service\StaticPagesService;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;

final class ImportBzionCommandTest extends ImportCommandTestCase
{
    protected function commandName(): string
    {
        return 'app:import:bzion';
    }

    protected function arguments(): array
    {
        return [...parent::arguments(), 'website' => 'https://old.example.org'];
    }

    protected function oldTables(): array
    {
        return [
            'CREATE TABLE migration_log (version INTEGER, migration_name TEXT)',
            "INSERT INTO migration_log VALUES (20180114092648, 'LastOfTheRelease')",
            'CREATE TABLE countries (id INTEGER PRIMARY KEY, iso TEXT)',
            "INSERT INTO countries VALUES (1, 'XX'), (2, 'DE'), (3, 'AN')",
            "CREATE TABLE players (id INTEGER PRIMARY KEY, bzid TEXT DEFAULT '', team INTEGER, username TEXT, status TEXT DEFAULT 'active',
                outdated INTEGER DEFAULT 0, description TEXT, country INTEGER DEFAULT 1, timezone TEXT DEFAULT 'UTC',
                joined TEXT DEFAULT '2015-01-01 00:00:00', last_login TEXT, admin_notes TEXT, avatar TEXT DEFAULT '')",
            "CREATE TABLE teams (id INTEGER PRIMARY KEY, name TEXT, description TEXT, created TEXT DEFAULT '2014-01-01 00:00:00', leader INTEGER, status TEXT DEFAULT 'open', avatar TEXT DEFAULT '')",
            "CREATE TABLE bans (id INTEGER PRIMARY KEY, player INTEGER, expiration TEXT, reason TEXT DEFAULT 'Cheating', created TEXT DEFAULT '2016-01-01 00:00:00',
                author INTEGER, is_soft_ban INTEGER DEFAULT 0, status TEXT DEFAULT 'public')",
            "CREATE TABLE servers (id INTEGER PRIMARY KEY, name TEXT, domain TEXT, port INTEGER DEFAULT 5154, owner INTEGER, status TEXT DEFAULT 'active')",
            "CREATE TABLE matches (id INTEGER PRIMARY KEY, team_a INTEGER, team_b INTEGER, team_a_points INTEGER DEFAULT 0, team_b_points INTEGER DEFAULT 0,
                timestamp TEXT DEFAULT '2016-02-01 20:00:00', updated TEXT DEFAULT '2016-02-02 08:00:00', duration INTEGER DEFAULT 30, entered_by INTEGER,
                status TEXT DEFAULT 'entered', team_a_color TEXT, team_b_color TEXT, match_type TEXT DEFAULT 'official', map INTEGER)",
            'CREATE TABLE maps (id INTEGER PRIMARY KEY, name TEXT, alias TEXT)',
            'CREATE TABLE match_participation (match_id INTEGER, user_id INTEGER, team_loyalty INTEGER)',
            "CREATE TABLE pages (id INTEGER PRIMARY KEY, name TEXT, alias TEXT, content TEXT, updated TEXT DEFAULT '2016-03-01 00:00:00', author INTEGER, home INTEGER, status TEXT DEFAULT 'live')",
            "CREATE TABLE conversations (id INTEGER PRIMARY KEY, subject TEXT, status TEXT DEFAULT 'active')",
            "CREATE TABLE messages (id INTEGER PRIMARY KEY, conversation_to INTEGER, player_from INTEGER, timestamp TEXT DEFAULT '2016-04-01 10:00:00', message TEXT,
                status TEXT DEFAULT 'visible', event_type TEXT)",
            'CREATE TABLE player_conversations (id INTEGER PRIMARY KEY, player INTEGER, conversation INTEGER, `read` INTEGER DEFAULT 1)',
            "CREATE TABLE news (id INTEGER PRIMARY KEY, subject TEXT, content TEXT, created TEXT DEFAULT '2016-01-01 00:00:00', author INTEGER, status TEXT DEFAULT 'published')",
        ];
    }

    public function testAPlayerComesOver(): void
    {
        $this->player(7, 'Anna', [
            'bzid' => '4711', 'country' => 2, 'timezone' => 'Europe/Berlin', 'description' => 'Tanks & tea',
            'joined' => '2014-05-06 07:08:09', 'last_login' => '2017-01-02 03:04:05', 'admin_notes' => 'Nice',
        ]);

        $this->import();

        $player = $this->entityManager->find(UserEntity::class, 7);
        self::assertNotNull($player, 'the old number stays, so old links can lead here');
        self::assertSame(['Anna', '4711', 'DE', 'Europe/Berlin', 'Tanks & tea', 'Nice'], [
            $player->username, $player->bzbbId, $player->country, $player->timezone, $player->description, $player->adminComments,
        ]);
        self::assertSame(UserStatusEnum::ACTIVE, $player->status);
        self::assertSame('2014-05-06T07:08:09+00:00', $player->createdAt?->format('c'));
        self::assertSame('2017-01-02T03:04:05+00:00', $player->lastLoginAt?->format('c'));
        self::assertStringContainsString('Players 1 1 0', $this->screen());
    }

    #[TestWith(['active', UserStatusEnum::ACTIVE])]
    #[TestWith(['reported', UserStatusEnum::ACTIVE])]
    #[TestWith(['banned', UserStatusEnum::ACTIVE])]
    #[TestWith(['disabled', UserStatusEnum::LOGIN_DISABLED])]
    #[TestWith(['test', UserStatusEnum::LOGIN_DISABLED])]
    #[TestWith(['deleted', UserStatusEnum::DELETED])]
    public function testTheStatusOfAnAccount(string $old, UserStatusEnum $expected): void
    {
        $this->player(7, 'Anna', ['status' => $old, 'description' => 'About me']);

        $this->import();

        $player = $this->entityManager->find(UserEntity::class, 7);
        self::assertSame($expected, $player?->status);
        // Nobody could read it on the old website any more.
        self::assertSame($expected === UserStatusEnum::ACTIVE ? 'About me' : '', $player->description);
    }

    /** "Unknown", and countries that do not exist any more. */
    #[TestWith([1])]
    #[TestWith([3])]
    public function testACountryWithoutACodeOfTodayIsLeftEmpty(int $country): void
    {
        $this->player(7, 'Anna', ['country' => $country]);

        $this->import();

        self::assertNull($this->entityManager->find(UserEntity::class, 7)?->country);
    }

    public function testAnEmptyDateDoesNotStopTheImport(): void
    {
        $this->player(7, 'Anna', ['joined' => '0000-00-00 00:00:00', 'last_login' => '0000-00-00 00:00:00', 'timezone' => 'Moon/Base']);

        $this->import();

        $player = $this->entityManager->find(UserEntity::class, 7);
        self::assertNull($player?->lastLoginAt);
        self::assertNull($player->timezone);
        self::assertSame(date('Y'), $player->createdAt?->format('Y'), 'unknown, so the day of the import');
    }

    public function testNewsComeOverWithTheirAuthor(): void
    {
        $this->player(7, 'Anna');
        $this->news(3, 'Season starts', '**Soon**', ['author' => 7]);
        $this->news(4, 'Old link only', 'Text', ['status' => 'revision']);
        $this->news(5, 'Not finished', 'Text', ['status' => 'draft']);

        $this->import();

        $entry = $this->entityManager->find(NewsEntity::class, 3);
        self::assertSame(['Season starts', '<p><strong>Soon</strong></p>', '**Soon**', 'Anna'], [
            $entry?->title, trim((string) $entry?->content), $entry->rawContent, $entry->getAuthorName(),
        ]);
        self::assertSame('2016-01-01T00:00:00+00:00', $entry->createdAt?->format('c'));
        self::assertNotNull($this->entityManager->find(NewsEntity::class, 4));
        self::assertNull($this->entityManager->find(NewsEntity::class, 5));
        self::assertStringContainsString('News 3 2 1', $this->screen());
        self::assertStringContainsString('Old link only', $this->report());
    }

    public function testAFailureInTheNewsLeavesNoPlayerBehind(): void
    {
        $this->player(7, 'Anna');
        $this->news(3, 'A secret subject', 'A secret text', ['created' => 'not a date']);

        self::assertSame(Command::FAILURE, $this->runImport());

        $this->assertNothingStored();
        self::assertStringContainsString('News', $this->screen());
        self::assertStringContainsString('old number 3', $this->screen());
        self::assertStringNotContainsString('secret', $this->report());
    }

    public function testWithoutAYesNothingIsWritten(): void
    {
        $this->player(7, 'Anna');

        self::assertSame(Command::SUCCESS, $this->runImport(write: false));

        $this->assertNothingStored();
        self::assertStringContainsString('Players 1 1 0', $this->screen());
        self::assertStringContainsString('Nothing was written', $this->screen());
    }

    public function testASecondImportStops(): void
    {
        $this->player(7, 'Anna');
        $this->import();

        self::assertSame(Command::FAILURE, $this->runImport());

        self::assertStringContainsString('is not empty', $this->screen());
        self::assertSame([1], $this->stored('SELECT COUNT(*) FROM bzowl_user'));
    }

    public function testAnUnknownStatusStopsBeforeAnythingIsWritten(): void
    {
        $this->player(7, 'Anna', ['status' => 'active,banned']);

        self::assertSame(Command::FAILURE, $this->runImport());

        self::assertStringContainsString('players.status is "active,banned" in 1 row', $this->screen());
        $this->assertNothingStored();
    }

    public function testStopsAtTheLaterSchemaAndNamesIt(): void
    {
        $this->old->executeStatement('ALTER TABLE players DROP COLUMN status');
        $this->old->executeStatement("INSERT INTO migration_log VALUES (20180214080518, 'StatusBecomesFlags')");

        self::assertSame(Command::FAILURE, $this->runImport());

        self::assertStringContainsString('players.status', $this->screen());
        self::assertStringContainsString('20180214080518', $this->screen());
    }

    public function testTheSecondOfTwoNamesThatDifferOnlyInCaseGetsItsOldNumber(): void
    {
        $this->player(7, 'Løkke', ['bzid' => '1', 'last_login' => '2015-01-01 00:00:00']);
        $this->player(8, 'LOKKE', ['bzid' => '2', 'last_login' => '2017-01-01 00:00:00']);
        $this->player(9, 'lokke', ['bzid' => '3', 'last_login' => '2018-01-01 00:00:00', 'outdated' => 1]);

        $this->import();

        self::assertSame(['Løkke_7', 'LOKKE', 'lokke_9'], $this->stored('SELECT username FROM bzowl_user ORDER BY id'));
        self::assertStringContainsString('lokke → lokke_9', $this->report());
    }

    /** Nobody can log in with it, so it must not hold a name somebody could bring from the forum. */
    public function testAnAccountWithoutAForumNumberNeverKeepsItsName(): void
    {
        $this->player(7, 'Anna', ['bzid' => '']);

        $this->import();

        self::assertSame(['Anna_7'], $this->stored('SELECT username FROM bzowl_user'));
        self::assertSame([null], $this->stored('SELECT external_id FROM bzowl_user'));
    }

    /** The console writes the whole command line into the log when a command fails. */
    #[TestWith(['mysql://reader:s3cret@localhost/old'])]
    #[TestWith(['mysql://reader@localhost/old?password=s3cret'])]
    public function testRefusesADatabaseAddressWithAPassword(string $address): void
    {
        $this->tester->setInputs(['', 'yes']);

        self::assertSame(Command::FAILURE, $this->tester->execute([...$this->arguments(), 'database-url' => $address]));

        self::assertStringContainsString('without the password', $this->screen());
        self::assertStringNotContainsString('s3cret', $this->screen());
    }

    public function testADatabaseThatCannotBeReachedIsNamedWithoutItsAddress(): void
    {
        self::assertSame(Command::FAILURE, $this->tester->execute(
            [...$this->arguments(), 'database-url' => 'mysql://reader@127.0.0.1:1/old'],
            ['interactive' => false],
        ));

        self::assertStringContainsString('The old database cannot be read', $this->screen());
    }

    public function testATeamComesOverWithItsCaptainAndMembers(): void
    {
        $this->player(7, 'Anna', ['team' => 3]);
        $this->player(8, 'Ben', ['team' => 3]);
        $this->team(3, 'Tigers', 7, ['description' => '**Roar**', 'created' => '2013-02-03 04:05:06', 'status' => 'closed']);

        $this->import();

        $team = $this->entityManager->find(TeamEntity::class, 3);
        self::assertSame(['Tigers', 'Anna', '**Roar**', false, false], [
            $team?->name, $team?->owner?->username, $team->rawDescription, $team->isPubliclyJoinable, $team->isDeactivated,
        ]);
        self::assertStringContainsString('<strong>Roar</strong>', $team->description);
        self::assertSame('2013-02-03T04:05:06+00:00', $team->created?->format('c'));
        self::assertSame([7, 8], $this->stored('SELECT id FROM bzowl_user WHERE team_id = 3 ORDER BY id'));
    }

    /** Here a deactivated team has no captain and no members (docs/domain/teams.md). */
    #[TestWith(['disabled', 'About us'])]
    #[TestWith(['deleted', ''])]
    public function testATeamThatIsGoneIsDeactivated(string $status, string $description): void
    {
        $this->player(7, 'Anna', ['team' => 3]);
        $this->team(3, 'Tigers', 7, ['status' => $status, 'description' => 'About us']);
        $this->match(1, ['team_a' => 3]);

        $this->import();

        $team = $this->entityManager->find(TeamEntity::class, 3);
        self::assertTrue($team?->isDeactivated);
        self::assertNull($team->owner);
        self::assertSame($description, $team->rawDescription);
        self::assertSame([null], $this->stored('SELECT team_id FROM bzowl_user'));
    }

    public function testADeletedTeamWithoutAMatchStaysOut(): void
    {
        $this->player(7, 'Anna', ['team' => 3]);
        $this->team(3, 'Tigers', 7, ['status' => 'deleted']);

        $this->import();

        self::assertSame([], $this->stored('SELECT id FROM bzowl_team'));
        self::assertStringContainsString('Teams 1 0 1', $this->screen());
    }

    /** A captain who left or was deleted. Such a team waits for an admin. */
    #[TestWith([['team' => null]])]
    #[TestWith([['team' => 3, 'status' => 'deleted']])]
    public function testACaptainWhoIsNotAMemberIsNotTakenOver(array $captain): void
    {
        $this->player(7, 'Anna', $captain);
        $this->player(8, 'Ben', ['team' => 3]);
        $this->team(3, 'Tigers', 7);

        $this->import();

        $team = $this->entityManager->find(TeamEntity::class, 3);
        self::assertNull($team?->owner);
        self::assertFalse($team->isDeactivated);
        self::assertStringContainsString('Tigers', $this->report());
        self::assertStringContainsString('without a captain', $this->report());
        self::assertSame([null, 3], $this->stored('SELECT team_id FROM bzowl_user ORDER BY id'));
    }

    public function testATeamWithoutMembersIsDeactivated(): void
    {
        $this->player(7, 'Anna');
        $this->team(3, 'Tigers', 7);

        $this->import();

        self::assertTrue($this->entityManager->find(TeamEntity::class, 3)?->isDeactivated);
        self::assertStringContainsString('without members', $this->report());
    }

    public function testATeamTheFormWouldRefuseComesOverAndIsNamed(): void
    {
        $this->player(7, 'Anna', ['team' => 3]);
        $this->team(3, 'Red', 7, ['description' => str_repeat('ä', 5001)]);

        $this->import();

        $team = $this->entityManager->find(TeamEntity::class, 3);
        self::assertSame('Red', $team?->name);
        self::assertSame(5000, mb_strlen($team->rawDescription));
        self::assertStringContainsString('Teams with a name the team form refuses: 1', $this->screen());
        self::assertStringContainsString('Team descriptions cut to 5000 characters: 1', $this->screen());
    }

    public function testAMatchOfTwoTeamsIsRatedByOurRules(): void
    {
        $this->twoTeams();
        $this->match(5, ['team_a' => 3, 'team_b' => 4, 'team_a_points' => 4, 'team_b_points' => 1, 'duration' => 20, 'entered_by' => 8], [7 => 0, 8 => 1]);
        $this->match(6, ['team_a' => 3, 'team_b' => 4, 'status' => 'deleted']);

        $this->import();

        $match = $this->entityManager->find(MatchEntity::class, 5);
        self::assertSame(MatchTypeEnum::OFFICIAL, $match?->type);
        self::assertSame('2016-02-01T20:00:00+00:00', $match->timestamp->format('c'));
        self::assertSame('2016-02-02T08:00:00+00:00', $match->createdAt->format('c'));
        self::assertSame(['0:20', 'Ben'], [$match->duration->format('%h:%I'), $match->createdBy->username]);
        [$tigers, $lions] = $match->results->toArray();
        self::assertSame(['Tigers', 4, 'Lions', 1], [$tigers->sideName(), $tigers->score, $lions->sideName(), $lions->score]);
        $change = $tigers->newRating - $tigers->oldRating;
        self::assertGreaterThan(0, $change);
        self::assertSame(-$change, $lions->newRating - $lions->oldRating);
        self::assertSame(['Anna'], $this->names($tigers));
        self::assertGreaterThan($tigers->participations[0]->oldRating, $tigers->participations[0]->newRating);
        self::assertStringContainsString('Matches 2 1 1', $this->screen());
    }

    public function testAMatchKeepsItsMap(): void
    {
        $this->twoTeams();
        $this->old->insert('maps', ['id' => 2, 'name' => ' Two  Castles ', 'alias' => null]);
        $this->match(5, ['team_a' => 3, 'team_b' => 4, 'map' => 2]);
        $this->match(6, ['team_a' => 3, 'team_b' => 4]);

        $this->import();

        self::assertSame(['Two Castles', null], [$this->entityManager->find(MatchEntity::class, 5)?->map, $this->entityManager->find(MatchEntity::class, 6)?->map]);
        self::assertSame([], $this->mapRules());
    }

    /** Game servers report the alias, so matches to come show the map by the name of the old ones. */
    public function testTheAliasOfAMapCountsAsTheMap(): void
    {
        $this->old->insert('maps', ['id' => 1, 'name' => 'Two Castles', 'alias' => 'castles']);
        $this->old->insert('maps', ['id' => 2, 'name' => 'HiX', 'alias' => 'hix']);
        $this->old->insert('maps', ['id' => 3, 'name' => 'Pillbox', 'alias' => '']);

        $this->import();

        self::assertSame(['castles' => 'Two Castles'], $this->mapRules());
        self::assertStringNotContainsString('Aliases of maps', $this->screen());
    }

    public function testAnAliasThatMeansAnotherMapAlreadyStaysOut(): void
    {
        $this->old->insert('maps', ['id' => 1, 'name' => 'HiX', 'alias' => 'pillbox']);
        $this->old->insert('maps', ['id' => 2, 'name' => 'Pillbox', 'alias' => 'box']);
        $this->old->insert('maps', ['id' => 3, 'name' => 'Boxes', 'alias' => 'BOX']);

        $this->import();

        self::assertSame(['box' => 'Pillbox'], $this->mapRules());
        self::assertStringContainsString('Aliases of maps that mean another map already, left out: 2', $this->screen());
    }

    public function testAnOfficialMatchOfATeamAgainstAColorRatesOnlyThePlayers(): void
    {
        $this->twoTeams();
        $this->match(5, ['team_a' => 3, 'team_a_color' => '', 'team_b_color' => 'red', 'team_a_points' => 2], [7 => 0, 8 => 1]);

        $this->import();

        $match = $this->entityManager->find(MatchEntity::class, 5);
        self::assertSame(MatchTypeEnum::OFFICIAL, $match?->type);
        [$tigers, $red] = $match->results->toArray();
        self::assertSame(['Tigers', null, 'Red', 'red'], [$tigers->sideName(), $tigers->teamColor, $red->sideName(), $red->teamColor]);
        self::assertNull($tigers->newRating);
        self::assertNotNull($tigers->participations[0]->newRating);
        self::assertNotNull($red->participations[0]->newRating);
    }

    /** An official match needs a league team here (docs/intent/match-api.md). */
    public function testAnOfficialMatchOfTwoColorsBecomesAFunMatch(): void
    {
        $this->twoTeams();
        $this->match(5, ['team_a_color' => 'red', 'team_b_color' => 'green'], [7 => 0, 8 => 1]);

        $this->import();

        self::assertSame(MatchTypeEnum::FUN, $this->entityManager->find(MatchEntity::class, 5)?->type);
        self::assertStringContainsString('Official matches without a league team, taken over as fun matches: 1', $this->screen());
    }

    /** The old website showed only the colors of such a match, whatever team was stored. */
    #[TestWith(['fm'])]
    #[TestWith(['special'])]
    public function testAFunMatchHasColors(string $type): void
    {
        $this->twoTeams();
        $this->match(5, ['match_type' => $type, 'team_a' => 3, 'team_a_color' => 'blue', 'team_b_color' => 'purple']);

        $this->import();

        $match = $this->entityManager->find(MatchEntity::class, 5);
        self::assertSame(MatchTypeEnum::FUN, $match?->type);
        self::assertSame(['Blue', 'Purple'], array_map(static fn(MatchResultEntity $side): string => $side->sideName(), $match->results->toArray()));
    }

    /** Nothing could name such a side, and the database would take it. */
    public function testAMatchWithASideThatHasNoTeamAndNoColorStaysOut(): void
    {
        $this->twoTeams();
        $this->match(5, ['team_a' => 3, 'team_b_color' => '']);

        $this->import();

        self::assertNull($this->entityManager->find(MatchEntity::class, 5));
        self::assertStringContainsString('without a team and without a color, left out: 1', $this->screen());
        self::assertStringContainsString('Match 5', $this->report());
    }

    /** The match form would ask for another color, or another team. */
    public function testAMatchTheFormWouldRefuseComesOverAndIsNamed(): void
    {
        $this->twoTeams();
        $this->match(5, ['match_type' => 'fm', 'team_a_color' => 'red', 'team_b_color' => 'red']);
        $this->match(6, ['team_a' => 3, 'team_b' => 3]);

        $this->import();

        self::assertNotNull($this->entityManager->find(MatchEntity::class, 5));
        self::assertSame(MatchTypeEnum::FUN, $this->entityManager->find(MatchEntity::class, 6)?->type, 'no team can win against itself');
        self::assertStringContainsString('same color or team on both sides: 2', $this->screen());
    }

    /** A game server reported a match when it was over, and the old website stored that time. */
    public function testAMatchFromAGameServerStartsItsDurationBeforeTheStoredTime(): void
    {
        $this->twoTeams();
        $this->match(5, ['team_a' => 3, 'team_b' => 4, 'timestamp' => '2016-02-01 20:30:00', 'updated' => '2016-02-01 20:30:01', 'duration' => 30, 'entered_by' => null]);

        $this->import();

        $match = $this->entityManager->find(MatchEntity::class, 5);
        self::assertSame('2016-02-01T20:00:00+00:00', $match?->timestamp->format('c'));
        self::assertSame('2016-02-01T20:30:01+00:00', $match->createdAt->format('c'));
    }

    public function testRatingsFollowTheStartOfAMatchFromAGameServer(): void
    {
        $this->twoTeams();
        $this->match(5, ['team_a' => 3, 'team_b' => 4, 'team_a_points' => 2, 'timestamp' => '2016-02-01 20:10:00', 'entered_by' => 8]);
        $this->match(6, ['team_a' => 3, 'team_b' => 4, 'team_a_points' => 2, 'timestamp' => '2016-02-01 20:30:00', 'duration' => 30, 'entered_by' => null]);

        $this->import();

        $second = $this->entityManager->find(MatchEntity::class, 5)?->results[0];
        $first = $this->entityManager->find(MatchEntity::class, 6)?->results[0];
        self::assertNotNull($first?->newRating);
        self::assertSame($first->newRating, $second?->oldRating);
    }

    public function testAMatchNobodyIsNamedForWasEnteredByTheTechnicalAccount(): void
    {
        $this->twoTeams();
        $this->match(5, ['team_a' => 3, 'team_b' => 4]);

        $this->import();

        $account = $this->entityManager->find(MatchEntity::class, 5)?->createdBy;
        self::assertSame([MatchReportService::API_USER_BZID, UserStatusEnum::LOGIN_DISABLED, 9], [$account?->bzbbId, $account?->status, $account?->id]);
    }

    public function testAConversationComesOver(): void
    {
        $this->player(7, 'Anna');
        $this->player(8, 'Ben');
        $this->conversation(1, 'Practice', [7 => 1, 8 => 0]);
        $this->message(11, 1, 7, 'Tonight?');
        $this->message(12, 1, 8, 'Yes!');
        $this->message(13, 1, 7, 'Great');

        $this->import();

        $last = $this->entityManager->find(MessageEntity::class, 13);
        self::assertSame(['Anna', 'Re: Practice', 'Great', 12], [$last?->sender?->username, $last?->subject, $last->content, $last->parent?->id]);
        self::assertSame('Practice', $last->parent->parent?->subject);
        self::assertSame('2016-04-01T10:00:00+00:00', $last->sentAt->format('c'));
        self::assertFalse($last->isAutomatic, 'a person wrote it');
        self::assertSame(['Ben'], $last->addressedUsers->map(static fn(UserEntity $user): ?string => $user->username)->getValues());
        self::assertSame([
            '11 7 outbox read', '11 8 inbox read',
            '12 7 inbox read', '12 8 outbox read',
            '13 7 outbox read', '13 8 inbox unread',
        ], $this->copies());
        self::assertStringContainsString('Messages 3 3 0', $this->screen());
    }

    public function testAPlayerWhoLeftGetsNoCopy(): void
    {
        $this->player(7, 'Anna');
        $this->player(8, 'Ben');
        $this->player(9, 'Left');
        $this->conversation(1, 'Practice', [7 => 1, 8 => 1]);
        $this->message(11, 1, 9, 'I wrote this before I left.');

        $this->import();

        self::assertSame(['11 7 inbox read', '11 8 inbox read'], $this->copies());
        $message = $this->entityManager->find(MessageEntity::class, 11);
        self::assertSame('Left', $message?->sender?->username);
        self::assertCount(0, $message->addressedTeams, 'the team of today may have other members');

        $reply = new MessageEntity();
        $anna = $this->entityManager->find(UserEntity::class, 7);
        static::getContainer()->get(MessageService::class)->addressReply($reply, $message, $anna, true);
        self::assertSame(['Ben'], $reply->addressedUsers->map(static fn(UserEntity $user): ?string => $user->username)->getValues());
    }

    #[TestWith(['deleted'])]
    #[TestWith(['disabled'])]
    public function testAConversationNobodyCouldOpenStaysOut(string $status): void
    {
        $this->player(7, 'Anna');
        $this->player(8, 'Ben');
        $this->conversation(1, 'Practice', [7 => 1, 8 => 1], $status);
        $this->message(11, 1, 7, 'Tonight?');

        $this->import();

        self::assertSame([], $this->stored('SELECT id FROM bzowl_message'));
    }

    public function testWhatNobodyCouldReadStaysOut(): void
    {
        $this->player(7, 'Anna');
        $this->player(8, 'Ben');
        $this->conversation(1, 'Practice', [7 => 0, 8 => 0]);
        $this->message(11, 1, 7, 'First');
        $this->message(12, 1, 8, 'Hidden', ['status' => 'hidden']);
        $this->message(13, 1, 8, 'Deleted', ['status' => 'deleted']);
        $this->message(14, 1, 8, 'Reported', ['status' => 'reported']);
        $this->message(15, 1, null, '{"who": 9}', ['event_type' => 'conversation.leave']);
        $this->message(16, 99, 7, 'Its conversation is gone');
        $this->conversation(2, 'Everybody left', []);
        $this->message(17, 2, 7, 'Nobody has this one');

        $this->import();

        self::assertSame([11, 14], $this->stored('SELECT id FROM bzowl_message ORDER BY id'));
        self::assertSame(11, $this->entityManager->find(MessageEntity::class, 14)?->parent?->id);
        self::assertSame(['11 7 outbox read', '11 8 inbox read', '14 7 inbox unread', '14 8 outbox read'], $this->copies(), 'only the last one can be unread');
        self::assertStringContainsString('Messages 7 2 5', $this->screen());
    }

    public function testNoSubjectAndNoTextOfAMessageIsReported(): void
    {
        $this->player(7, 'Anna');
        $this->player(8, 'Ben');
        $this->conversation(1, 'Secret subject', [7 => 1, 8 => 1]);
        $this->message(11, 1, 7, 'Secret text');
        $this->message(12, 1, 7, 'Secret text', ['timestamp' => 'Secret time']);

        self::assertSame(Command::FAILURE, $this->runImport());

        self::assertStringContainsString('Messages, old number 12', $this->screen());
        self::assertStringNotContainsString('Secret', $this->report());
        $this->assertNothingStored();
    }

    /** Admins can never read other users' private messages. */
    public function testAnAdminCannotReadATakenOverMessage(): void
    {
        $this->player(7, 'Anna');
        $this->player(8, 'Ben');
        $this->player(9, 'Admin');
        $this->conversation(1, 'Practice', [7 => 1, 8 => 1]);
        $this->message(11, 1, 7, 'Tonight?');

        $this->import();

        $message = $this->entityManager->find(MessageEntity::class, 11);
        $votes = [];
        foreach ([8, 9] as $id) {
            $user = $this->entityManager->find(UserEntity::class, $id);
            $user->setRoles(['ROLE_USER', 'ROLE_ADMIN']);
            $user->setPermissions([PermissionEnum::MESSAGE_VIEW->value]);
            $votes[] = static::getContainer()->get(AccessDecisionManagerInterface::class)
                ->decide(new UsernamePasswordToken($user, 'main', $user->getRoles()), [PermissionEnum::MESSAGE_VIEW->value], $message);
        }
        self::assertSame([true, false], $votes);
    }

    public function testATakenOverMessageSendsNoEmail(): void
    {
        $this->player(7, 'Anna');
        $this->player(8, 'Ben');
        $this->conversation(1, 'Practice', [7 => 1, 8 => 0]);
        $this->message(11, 1, 7, 'Tonight?');
        $this->import();

        $ben = $this->entityManager->find(UserEntity::class, 8);

        self::assertSame([], static::getContainer()->get(MessageRecipientRepository::class)->findWaitingForEmail($ben, new DateTimeImmutable()));
        self::assertSame([], static::getContainer()->get('messenger.transport.async')->get());
    }

    public function testThePicturesComeOver(): void
    {
        $this->player(7, 'Anna', ['team' => 3, 'avatar' => '/web/players/7.png']);
        $this->player(8, 'Ben', ['status' => 'deleted', 'avatar' => '/web/players/8.png']);
        $this->team(3, 'Tigers', 7, ['avatar' => '/web/teams/3.png']);
        $this->web = array_fill_keys(
            ['https://old.example.org/web/players/7.png', 'https://old.example.org/web/players/8.png', 'https://old.example.org/web/teams/3.png'],
            new MockResponse(self::png()),
        );

        $this->import();

        $anna = $this->entityManager->find(UserEntity::class, 7)?->avatarFilename;
        self::assertStringEndsWith('.png', (string) $anna);
        self::assertSame(self::png(), $this->pictures->read((string) $anna));
        self::assertNull($this->entityManager->find(UserEntity::class, 8)?->avatarFilename);
        self::assertNotNull($this->entityManager->find(TeamEntity::class, 3)?->avatarFilename);
        self::assertCount(2, $this->storedPictures());
        self::assertStringContainsString('Pictures 2 2 0', $this->screen());
    }

    public function testAMissingPictureDoesNotStopTheImport(): void
    {
        $this->player(7, 'Anna', ['avatar' => '/web/gone.png']);
        $this->player(8, 'Ben', ['avatar' => '/web/there.png']);
        $this->web['https://old.example.org/web/there.png'] = new MockResponse(self::png());

        $this->import();

        self::assertNull($this->entityManager->find(UserEntity::class, 7)?->avatarFilename);
        self::assertNotNull($this->entityManager->find(UserEntity::class, 8)?->avatarFilename);
        self::assertStringContainsString('Pictures that could not be fetched: 1', $this->screen());
        self::assertStringContainsString('Anna: the answer was 404', $this->report());
    }

    /** Only from the website the operator named. */
    #[TestWith(['//evil.example.org/a.png'])]
    #[TestWith(['@evil.example.org/a.png'])]
    #[TestWith(['https://evil.example.org/a.png'])]
    public function testAPictureElsewhereIsNotFetched(string $path): void
    {
        $this->player(7, 'Anna', ['avatar' => $path]);

        $this->import();

        self::assertSame([], $this->askedFor);
        self::assertStringContainsString('Anna: not an address of the old website', $this->report());
    }

    public function testAFailureLeavesNoPicturesBehind(): void
    {
        $this->player(7, 'Anna', ['avatar' => '/web/7.png']);
        $this->web['https://old.example.org/web/7.png'] = new MockResponse((function (): iterable {
            // Somebody logs in while the pictures are fetched.
            $this->entityManager->getConnection()->executeStatement("INSERT INTO bzowl_user (username, roles, permissions, status, created_at) VALUES ('Early', '[]', '[]', 'active', '2016-01-01 00:00:00')");
            yield self::png();
        })());

        self::assertSame(Command::FAILURE, $this->runImport());

        self::assertStringContainsString('This website is not empty', $this->screen());
        self::assertSame([], $this->storedPictures());
        self::assertSame(['Early'], $this->stored('SELECT username FROM bzowl_user'));
    }

    public function testWithoutAYesNoPictureIsFetched(): void
    {
        $this->player(7, 'Anna', ['avatar' => '/web/7.png']);

        $this->runImport(write: false);

        self::assertSame([], $this->askedFor);
    }

    public function testNeedsTheAddressOfTheOldWebsite(): void
    {
        $this->tester->setInputs(['', 'yes']);

        self::assertSame(Command::FAILURE, $this->tester->execute(['website' => 'old.example.org'] + $this->arguments()));

        self::assertStringContainsString('https://www.example.org', $this->screen());
        $this->assertNothingStored();
    }

    public function testAPublicBanComesOver(): void
    {
        $this->player(7, 'Anna');
        $this->player(8, 'Admin');
        $this->ban(1, 7, 8, ['reason' => 'Bad words', 'expiration' => '2016-02-01 00:00:00']);

        $this->import();

        $ban = $this->entityManager->getRepository(UserBanEntity::class)->findAll()[0] ?? null;
        self::assertSame(['Anna', 'Admin', 'Bad words'], [$ban?->user->username, $ban?->createdBy?->username, $ban?->reason]);
        self::assertSame('2016-01-01T00:00:00+00:00', $ban->createdAt?->format('c'));
        self::assertSame('2016-02-01T00:00:00+00:00', $ban->endsAt?->format('c'));
    }

    public function testAnAccountMarkedBannedGetsNoBan(): void
    {
        $this->player(7, 'Anna', ['status' => 'banned']);

        $this->import();

        self::assertSame([], $this->stored('SELECT id FROM bzowl_user_ban'));
        self::assertStringContainsString('marked "banned"', $this->screen());
        self::assertStringContainsString('Anna', $this->report());
    }

    #[TestWith([['status' => 'hidden']])]
    #[TestWith([['is_soft_ban' => 1]])]
    public function testAHiddenBanStaysOutAndIsInTheReport(array $ban): void
    {
        $this->player(7, 'Anna');
        $this->player(8, 'Admin');
        $this->ban(1, 7, 8, $ban);
        $this->ban(2, 7, 8, [...$ban, 'expiration' => '2016-02-01 00:00:00']);
        $this->ban(3, 7, 8, ['status' => 'deleted']);

        $this->import();

        self::assertSame([], $this->stored('SELECT id FROM bzowl_user_ban'));
        self::assertStringContainsString('not public and still running, left out: 1', $this->screen());
    }

    /** Here a player has one running ban at most. */
    public function testOfSeveralRunningBansTheLongestComesOver(): void
    {
        $this->player(7, 'Anna');
        $this->player(8, 'Admin');
        $this->ban(1, 7, 8, ['reason' => 'Until 2990', 'expiration' => '2990-01-01 00:00:00']);
        $this->ban(2, 7, 8, ['reason' => 'For good']);
        $this->ban(3, 7, 8, ['reason' => 'Over', 'expiration' => '2016-02-01 00:00:00']);

        $this->import();

        self::assertSame(['For good', 'Over'], $this->stored('SELECT reason FROM bzowl_user_ban ORDER BY reason'));
    }

    public function testServersComeOverOnce(): void
    {
        $this->player(7, 'Anna');
        $this->old->insert('servers', ['id' => 1, 'name' => 'Match 1', 'domain' => 'Bz.example.org', 'port' => 5155, 'owner' => 7]);
        $this->old->insert('servers', ['id' => 2, 'name' => 'Match 2', 'domain' => 'bz.example.org', 'port' => 5155, 'owner' => 7]);
        $this->old->insert('servers', ['id' => 3, 'name' => 'match 1', 'domain' => 'bz.example.org', 'port' => 5156, 'owner' => 7]);
        $this->old->insert('servers', ['id' => 4, 'name' => 'Gone', 'domain' => 'gone.example.org', 'owner' => 7, 'status' => 'disabled']);

        $this->import();

        $server = $this->entityManager->getRepository(ServerEntity::class)->findAll();
        self::assertCount(1, $server);
        self::assertSame(['Match 1', 'Bz.example.org', 5155, 'Anna', null], [$server[0]->name, $server[0]->host, $server[0]->port, $server[0]->owner, $server[0]->lastPlayerUpdate]);
        self::assertStringContainsString('Servers 4 1 3', $this->screen());
    }

    public function testATakenOverPageCanBeEditedAtOnce(): void
    {
        $this->player(7, 'Anna');
        $this->page(1, 'Map list', 'map-list', '# Maps');

        $this->import();

        $pages = static::getContainer()->get(StaticPagesService::class);
        self::assertSame('Map list', $pages->find('/map-list/')?->title);
        $text = $pages->findForEdit('/map-list/');
        self::assertFalse($text->isOldText);
        self::assertSame(['# Maps', '<h1>Maps</h1>', 1], [$text->markdown, trim($text->content), $text->number]);
        self::assertSame(['2016-03-01 00:00:00'], $this->stored('SELECT created_at FROM bzowl_static_page_version'));
    }

    public function testTheRulesBecomeThePageRules(): void
    {
        $this->player(7, 'Anna');
        $this->page(1, 'League rules', 'rules', 'Be kind.');

        $this->import();

        $page = static::getContainer()->get(StaticPagesService::class)->find('/Rules/');
        self::assertSame(['/Rules/', 'League rules', '<p>Be kind.</p>'], [$page?->address, $page?->title, trim((string) $page?->content)]);
    }

    /** The front page here has a welcome text of its own, and data below it. */
    public function testTheOldFrontPageStaysOutAndIsNamed(): void
    {
        $this->player(7, 'Anna');
        $this->page(1, 'Old front page', 'home', 'Hello', ['home' => 1]);
        $this->page(2, 'Only by link', 'secret', 'Hello', ['status' => 'revision']);
        $this->page(3, 'With a picture', null, '![Map](https://example.com/map.png) Hello');

        $this->import();

        self::assertSame(['/secret/', '/With-a-picture/'], $this->stored('SELECT page FROM bzowl_static_pages ORDER BY id'));
        self::assertStringContainsString('Old front page', $this->report());
        self::assertStringContainsString('Only by link', $this->report());
        self::assertStringContainsString('With a picture', $this->report());
    }

    public function testAPageAtAnAddressOfThisWebsiteStopsTheImport(): void
    {
        $this->player(7, 'Anna');
        $this->page(1, 'Our teams', 'teams', 'Hello');

        self::assertSame(Command::FAILURE, $this->runImport());

        self::assertStringContainsString('The page "Our teams" has the address /teams/, which this website needs', $this->screen());
        $this->assertNothingStored();
    }

    /** @param array<string, mixed> $values */
    private function team(int $id, string $name, int $leader, array $values = []): void
    {
        $this->old->insert('teams', ['id' => $id, 'name' => $name, 'leader' => $leader, ...$values]);
    }

    /** @param array<int, int> $players player => whether they read it, 0 or 1 */
    private function conversation(int $id, string $subject, array $players, string $status = 'active'): void
    {
        $this->old->insert('conversations', ['id' => $id, 'subject' => $subject, 'status' => $status]);
        foreach ($players as $player => $read) {
            $this->old->insert('player_conversations', ['player' => $player, 'conversation' => $id, '`read`' => $read]);
        }
    }

    /** @param array<string, mixed> $values */
    private function message(int $id, int $conversation, ?int $from, string $text, array $values = []): void
    {
        $this->old->insert('messages', ['id' => $id, 'conversation_to' => $conversation, 'player_from' => $from, 'message' => $text, ...$values]);
    }

    /** @return list<string> message, player, folder, and status of every copy */
    private function copies(): array
    {
        return $this->stored("SELECT message_id || ' ' || user_id || ' ' || folder || ' ' || status FROM bzowl_message_recipient WHERE is_deleted = 0 ORDER BY message_id, user_id");
    }

    /** @return array<string, string> alias => name */
    private function mapRules(): array
    {
        return array_column(array_map(
            static fn(MapAliasEntity $rule): array => [$rule->alias, $rule->name],
            $this->entityManager->getRepository(MapAliasEntity::class)->findBy([], ['id' => 'ASC']),
        ), 1, 0);
    }

    /** Tigers (3) with Anna (7), and Lions (4) with Ben (8). */
    private function twoTeams(): void
    {
        $this->player(7, 'Anna', ['team' => 3]);
        $this->player(8, 'Ben', ['team' => 4]);
        $this->team(3, 'Tigers', 7);
        $this->team(4, 'Lions', 8);
    }

    /** @return list<string|null> */
    private function names(MatchResultEntity $side): array
    {
        return array_map(static fn(UserEntity $player): ?string => $player->username, $side->getParticipants());
    }

    /**
     * @param array<string, mixed> $values
     * @param array<int, int>      $players player => side, 0 or 1
     */
    private function match(int $id, array $values, array $players = []): void
    {
        $this->old->insert('matches', ['id' => $id, ...$values]);
        foreach ($players as $player => $side) {
            $this->old->insert('match_participation', ['match_id' => $id, 'user_id' => $player, 'team_loyalty' => $side]);
        }
    }

    /** @param array<string, mixed> $values */
    private function ban(int $id, int $player, int $author, array $values = []): void
    {
        $this->old->insert('bans', ['id' => $id, 'player' => $player, 'author' => $author, ...$values]);
    }

    /** @param array<string, mixed> $values */
    private function page(int $id, string $name, ?string $alias, string $content, array $values = []): void
    {
        $this->old->insert('pages', ['id' => $id, 'name' => $name, 'alias' => $alias, 'content' => $content, 'author' => 7, ...$values]);
    }

    /** @param array<string, mixed> $values */
    private function player(int $id, string $name, array $values = []): void
    {
        $this->old->insert('players', ['id' => $id, 'username' => $name, 'bzid' => (string) (1000 + $id), ...$values]);
    }

    /** @param array<string, mixed> $values */
    private function news(int $id, string $subject, string $content, array $values = []): void
    {
        $this->old->insert('news', ['id' => $id, 'subject' => $subject, 'content' => $content, ...$values]);
    }
}
