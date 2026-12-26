<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Entity\NewsEntity;
use App\Entity\ServerEntity;
use App\Entity\TeamEntity;
use App\Entity\UserBanEntity;
use App\Entity\UserEntity;
use App\Enum\UserStatusEnum;
use App\Service\StaticPagesService;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Console\Command\Command;

final class ImportBzionCommandTest extends ImportCommandTestCase
{
    protected function commandName(): string
    {
        return 'app:import:bzion';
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
                joined TEXT DEFAULT '2015-01-01 00:00:00', last_login TEXT, admin_notes TEXT)",
            "CREATE TABLE teams (id INTEGER PRIMARY KEY, name TEXT, description TEXT, created TEXT DEFAULT '2014-01-01 00:00:00', leader INTEGER, status TEXT DEFAULT 'open')",
            "CREATE TABLE bans (id INTEGER PRIMARY KEY, player INTEGER, expiration TEXT, reason TEXT DEFAULT 'Cheating', created TEXT DEFAULT '2016-01-01 00:00:00',
                author INTEGER, is_soft_ban INTEGER DEFAULT 0, status TEXT DEFAULT 'public')",
            "CREATE TABLE servers (id INTEGER PRIMARY KEY, name TEXT, domain TEXT, port INTEGER DEFAULT 5154, owner INTEGER, status TEXT DEFAULT 'active')",
            "CREATE TABLE matches (id INTEGER PRIMARY KEY, team_a INTEGER, team_b INTEGER, timestamp TEXT DEFAULT '2016-02-01 20:00:00', status TEXT DEFAULT 'entered')",
            "CREATE TABLE pages (id INTEGER PRIMARY KEY, name TEXT, alias TEXT, content TEXT, updated TEXT DEFAULT '2016-03-01 00:00:00', author INTEGER, home INTEGER, status TEXT DEFAULT 'live')",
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

    /** @param array<string, mixed> $values */
    private function match(int $id, array $values): void
    {
        $this->old->insert('matches', ['id' => $id, ...$values]);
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
