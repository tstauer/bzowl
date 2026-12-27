<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Controller\BanController;
use App\Entity\MatchEntity;
use App\Entity\MatchResultEntity;
use App\Entity\MessageEntity;
use App\Entity\NewsEntity;
use App\Entity\PathEntity;
use App\Entity\ServerEntity;
use App\Entity\TeamEntity;
use App\Entity\UserBanEntity;
use App\Entity\UserEntity;
use App\Enum\MatchTypeEnum;
use App\Enum\UserStatusEnum;
use App\Service\HomePageService;
use App\Service\MessageService;
use App\Service\StaticPagesService;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\HttpClient\Response\MockResponse;

final class ImportBzOwlCommandTest extends ImportCommandTestCase
{
    protected function commandName(): string
    {
        return 'app:import:bz-owl';
    }

    protected function arguments(): array
    {
        return [...parent::arguments(), '--timezone' => 'Europe/Berlin'];
    }

    /** The columns the import reads, as in bz-owl.sql. */
    protected function oldTables(): array
    {
        return [
            'CREATE TABLE misc_data (`db.version` INTEGER)',
            'INSERT INTO misc_data VALUES (5)',
            "CREATE TABLE users (id INTEGER PRIMARY KEY, external_id TEXT DEFAULT '', teamid INTEGER DEFAULT 0, name TEXT, status TEXT DEFAULT 'active')",
            "CREATE TABLE users_profile (id INTEGER PRIMARY KEY, userid INTEGER, location INTEGER DEFAULT 1, raw_user_comment TEXT DEFAULT '', raw_admin_comments TEXT DEFAULT '',
                joined TEXT DEFAULT '2010-01-01 12:00:00', last_login TEXT DEFAULT '0000-00-00 00:00:00', logo_url TEXT)",
            'CREATE TABLE countries (id INTEGER PRIMARY KEY, name TEXT)',
            "INSERT INTO countries VALUES (1, 'here be dragons'), (2, 'Germany'), (3, 'Democratic Republic of the Congo'), (4, 'Bosnia and Herzegovina')",
            'CREATE TABLE teams (id INTEGER PRIMARY KEY, name TEXT, leader_userid INTEGER DEFAULT 0)',
            'CREATE TABLE teams_overview (teamid INTEGER PRIMARY KEY, any_teamless_player_can_join INTEGER DEFAULT 1, deleted INTEGER DEFAULT 1)',
            "CREATE TABLE teams_profile (teamid INTEGER PRIMARY KEY, description TEXT DEFAULT '', raw_description TEXT DEFAULT '', created TEXT DEFAULT '2010-06-01', logo_url TEXT)",
            'CREATE TABLE matches (id INTEGER PRIMARY KEY, userid INTEGER, timestamp TEXT, team1_id INTEGER, team2_id INTEGER, team1_points INTEGER, team2_points INTEGER, duration INTEGER DEFAULT 30)',
            'CREATE TABLE matches_edit_stats (id INTEGER PRIMARY KEY, match_id INTEGER, userid INTEGER)',
            'CREATE TABLE pmsystem_msg_storage (id INTEGER PRIMARY KEY, author_id INTEGER, subject TEXT, timestamp TEXT, message TEXT)',
            "CREATE TABLE pmsystem_msg_users (msgid INTEGER, userid INTEGER, folder TEXT DEFAULT 'inbox', msg_status TEXT DEFAULT 'new', msg_replied_to_msgid INTEGER)",
            'CREATE TABLE servertracker (id INTEGER PRIMARY KEY, servername TEXT, serveraddress TEXT, owner TEXT)',
            'CREATE TABLE static_pages (id INTEGER PRIMARY KEY, author INTEGER, page TEXT, content TEXT, raw_content TEXT, last_modified TEXT)',
            'CREATE TABLE cms_paths (id INTEGER PRIMARY KEY, request_path TEXT, title TEXT, addon TEXT)',
            'CREATE TABLE newssystem (id INTEGER PRIMARY KEY, title TEXT, timestamp TEXT, author TEXT, msg TEXT, raw_msg TEXT, page TEXT)',
        ];
    }

    #[TestWith([null])]
    #[TestWith(['Berlin'])]
    public function testNeedsTheTimeZoneOfTheOldWebsite(?string $timeZone): void
    {
        $this->tester->setInputs(['', 'yes']);

        self::assertSame(Command::FAILURE, $this->tester->execute(array_filter(['--timezone' => $timeZone] + $this->arguments())));

        self::assertStringContainsString('--timezone=Europe/Berlin', $this->screen());
        $this->assertNothingStored();
    }

    #[TestWith(['active', UserStatusEnum::ACTIVE])]
    #[TestWith(['deleted', UserStatusEnum::DELETED])]
    #[TestWith(['login disabled', UserStatusEnum::LOGIN_DISABLED])]
    public function testTakesOverTheStatusOfAnAccount(string $oldStatus, UserStatusEnum $expected): void
    {
        $this->player(7, 'Anna', ['status' => $oldStatus]);

        $this->import();

        self::assertSame($expected, $this->entityManager->find(UserEntity::class, 7)?->status);
    }

    public function testABannedAccountBecomesActiveWithABanWithoutAnEnd(): void
    {
        $this->player(7, 'Anna', ['status' => 'banned']);

        $this->import();

        self::assertSame(UserStatusEnum::ACTIVE, $this->entityManager->find(UserEntity::class, 7)?->status);
        $bans = $this->entityManager->getRepository(UserBanEntity::class)->findAll();
        self::assertCount(1, $bans);
        self::assertSame(['Anna', 'Banned on the old website.', null, null, null], [$bans[0]->user->username, $bans[0]->reason, $bans[0]->endsAt, $bans[0]->createdAt, $bans[0]->createdBy]);
        self::assertStringContainsString('Bans 1 1 0', $this->screen());
    }

    public function testStopsAtAStatusItDoesNotKnow(): void
    {
        $this->player(7, 'Anna', ['status' => 'active,banned']);

        self::assertSame(Command::FAILURE, $this->runImport());

        self::assertStringContainsString('users.status is "active,banned" in 1 row.', $this->screen());
        $this->assertNothingStored();
    }

    public function testAnAccountComesOverWithItsProfile(): void
    {
        $this->player(7, 'Tom &amp; Anna', profile: [
            'raw_user_comment' => 'I [b]like[/b] tanks.', 'raw_admin_comments' => 'Careful', 'last_login' => '2013-07-01 10:00:00', 'location' => 2,
        ]);
        $this->player(8, 'Ben', profile: ['location' => 1]);
        $this->player(9, 'Cleo', profile: ['location' => 3]);
        $this->player(10, 'Dora', profile: ['location' => 4]);
        $this->old->insert('users', ['id' => 11, 'name' => 'No profile', 'external_id' => 'f11']);

        $this->import();

        $anna = $this->entityManager->find(UserEntity::class, 7);
        self::assertSame(['Tom & Anna', 'f7', 'I [b]like[/b] tanks.', 'Careful', 'DE'], [$anna?->username, $anna?->bzbbId, $anna?->description, $anna?->adminComments, $anna?->country]);
        self::assertSame('2010-01-01T12:00:00+00:00', $anna->createdAt?->format('c'), 'these two times are in UTC');
        self::assertSame('2013-07-01T10:00:00+00:00', $anna->lastLoginAt?->format('c'));
        self::assertSame(['DE', null, 'CD', 'BA', null], $this->stored('SELECT country FROM bzowl_user ORDER BY id'));
    }

    /** One of them had a password of its own for the old website, and none for the forum. */
    public function testOfTwoAccountsWithOneNameTheLastOneHereKeepsIt(): void
    {
        $this->player(7, 'Anna', profile: ['last_login' => '2011-01-01 00:00:00']);
        $this->player(8, 'Anna', profile: ['last_login' => '2013-01-01 00:00:00']);
        $this->player(9, 'ANNA', ['external_id' => ''], ['last_login' => '2014-01-01 00:00:00']);
        $this->player(10, 'Again', ['external_id' => 'f8'], ['last_login' => '2012-01-01 00:00:00']);

        $this->import();

        self::assertSame(['Anna_7', 'Anna', 'ANNA_9', 'Again_10'], $this->stored('SELECT username FROM bzowl_user ORDER BY id'));
        self::assertSame(['f7', 'f8', null, null], $this->stored('SELECT external_id FROM bzowl_user ORDER BY id'));
        self::assertStringContainsString('forum number of another one: only the first can log in: 1', $this->screen());
    }

    public function testATeamComesOverWithItsCaptainAndMembers(): void
    {
        $this->player(7, 'Anna', ['teamid' => 3]);
        $this->player(8, 'Ben', ['teamid' => 3]);
        $this->team(3, 'Cats &amp; Dogs', 7, ['any_teamless_player_can_join' => 0], ['description' => '<b>Roar</b>', 'raw_description' => '[b]Roar[/b]', 'created' => '2012-06-15']);

        $this->import();

        $team = $this->entityManager->find(TeamEntity::class, 3);
        self::assertSame(['Cats & Dogs', 'Anna', false, false], [$team?->name, $team?->owner?->username, $team->isPubliclyJoinable, $team->isDeactivated]);
        self::assertStringContainsString('<b>Roar</b>', $team->description);
        self::assertSame('2012-06-14T22:00:00+00:00', $team->created?->format('c'), 'midnight in Berlin');
        self::assertSame([3, 3], $this->stored('SELECT team_id FROM bzowl_user'));
    }

    /** There the column has another name, and the names of the teams are no longer encoded. */
    public function testReadsTheTeamsOfTheNewerDatabase(): void
    {
        $this->old->executeStatement('ALTER TABLE teams_overview RENAME COLUMN any_teamless_player_can_join TO `open`');
        $this->player(7, 'Anna', ['teamid' => 3]);
        $this->team(3, 'R&amp;D', 7, ['open' => 0]);

        $this->import();

        $team = $this->entityManager->find(TeamEntity::class, 3);
        self::assertSame(['R&amp;D', false], [$team?->name, $team?->isPubliclyJoinable]);
    }

    public function testNamesAMissingColumn(): void
    {
        $this->old->executeStatement('ALTER TABLE teams_overview DROP COLUMN any_teamless_player_can_join');

        self::assertSame(Command::FAILURE, $this->runImport());

        self::assertStringContainsString('version 5', $this->screen());
        self::assertStringContainsString('Missing: teams_overview.any_teamless_player_can_join', $this->screen());
    }

    /** The newer website stored only the source of a changed description, not its HTML. */
    public function testAnOutdatedDescriptionDoesNotReplaceTheNewOne(): void
    {
        $this->player(7, 'Anna', ['teamid' => 3]);
        $this->team(3, 'Tigers', 7, profile: ['description' => '<b>Old</b> text', 'raw_description' => 'New [i]text[/i]']);

        $this->import();

        self::assertSame('New [i]text[/i]', $this->entityManager->find(TeamEntity::class, 3)?->rawDescription);
        self::assertStringContainsString('Team descriptions with marks such as [b]: 1', $this->screen());
    }

    public function testADeletedTeamIsDeactivatedOrStaysOut(): void
    {
        $this->player(7, 'Anna');
        $this->team(3, 'Played', 7, ['deleted' => 2]);
        $this->team(4, 'Never played', 7, ['deleted' => 2]);
        $this->match(1, 7, 3, 3, 1, 0);

        $this->import();

        self::assertSame([3], $this->stored('SELECT id FROM bzowl_team WHERE is_deactivated = 1'));
        self::assertSame([3], $this->stored('SELECT id FROM bzowl_team'));
    }

    public function testServersComeOver(): void
    {
        $this->old->insert('servertracker', ['id' => 1, 'servername' => 'Match 1', 'serveraddress' => 'bz.example.org:5155', 'owner' => 'Anna']);
        $this->old->insert('servertracker', ['id' => 2, 'servername' => '', 'serveraddress' => 'other.example.org', 'owner' => '']);

        $this->import();

        $servers = array_map(
            static fn(ServerEntity $server): array => [$server->name, $server->host, $server->port, $server->owner],
            $this->entityManager->getRepository(ServerEntity::class)->findBy([], ['id' => 'ASC']),
        );
        self::assertSame([['Match 1', 'bz.example.org', 5155, 'Anna'], ['other.example.org', 'other.example.org', 5154, '']], $servers);
    }

    public function testBoldTextOfAnOldNewsEntryIsBold(): void
    {
        $this->player(7, 'Tom &amp; Anna');
        $this->news(5, 'News/', 'Q&A', 'Tom &amp; Anna', '<b>Season</b> opens<br />' . "\n" . 'soon', '[b]Season[/b] opens');

        $this->import();

        $entry = $this->entityManager->find(NewsEntity::class, 5);
        self::assertSame(['Q&A', 'Tom & Anna', null], [$entry?->title, $entry?->author?->username, $entry?->authorOverride]);
        self::assertStringContainsString('<b>Season</b> opens', $entry->content);
        self::assertStringNotContainsString('[b]', $entry->rawContent, 'an edit keeps it bold');
        self::assertSame('2013-01-01T11:00:00+00:00', $entry->createdAt->format('c'));
    }

    /** The old website stored the path as the visitor typed it, the table's default is "news". */
    #[TestWith(['News/', HomePageService::NEWS_PAGE])]
    #[TestWith(['news/', HomePageService::NEWS_PAGE])]
    #[TestWith(['news', HomePageService::NEWS_PAGE])]
    #[TestWith(['Bans/', BanController::OLD_PAGE])]
    #[TestWith(['bans/', BanController::OLD_PAGE])]
    public function testAnOldEntryIsInTheNewsOrInTheListOfBans(string $oldPage, string $page): void
    {
        $this->news(5, $oldPage, 'Season opens', 'Somebody gone', 'Text');

        $this->import();

        $entry = $this->entityManager->find(NewsEntity::class, 5);
        self::assertSame([$page, null, 'Somebody gone'], [$entry?->page, $entry?->author, $entry?->authorOverride]);
    }

    public function testAnOldPageOpensAtItsOldAddress(): void
    {
        // The old website stored its paths without the slash in front.
        $this->page('Rules/', 'Rules', '<p>Be kind.</p>');
        $this->page('Links/', 'Our links', '<p>Some links</p>');
        $this->page('/', 'Home', '<p>Old welcome.</p>');

        $this->import();

        $pages = static::getContainer()->get(StaticPagesService::class);
        self::assertSame(['Rules', '<p>Be kind.</p>'], [$pages->find('/Rules/')?->title, $pages->find('/Rules/')?->content]);
        self::assertSame(['Our links', '<p>Some links</p>'], [$pages->find('/Links/')?->title, $pages->find('/Links/')?->content]);
        self::assertTrue($pages->findForEdit('/Links/')->isOldText, 'its source is not Markdown');
        self::assertSame('<p>Old welcome.</p>', $pages->getContent('/'), 'the text of the home page');
        self::assertStringContainsString('Pages 3 3 0', $this->screen());
    }

    #[TestWith(['PM/', 'pmSystem'])]
    #[TestWith(['News/', 'newsSystem'])]
    #[TestWith(['Teams/', 'teamSystem'])]
    #[TestWith(['Matches/', 'matchServices'])]
    public function testAnOldPageOfAnotherAddOnDoesNotBecomeAnEmptyPage(string $path, string $addon): void
    {
        $this->old->insert('cms_paths', ['request_path' => $path, 'title' => 'Old', 'addon' => $addon]);

        $this->import();

        self::assertSame([], $this->entityManager->getRepository(PathEntity::class)->findAll());
    }

    public function testAPageAtAnAddressOfThisWebsiteStopsTheImport(): void
    {
        $this->page('Teams/', 'Our teams', '<p>Hello</p>');

        self::assertSame(Command::FAILURE, $this->runImport());

        self::assertStringContainsString('The page "Our teams" has the address /Teams/, which this website needs', $this->screen());
        $this->assertNothingStored();
    }

    public function testAMatchComesOverAndIsRatedByOurRules(): void
    {
        $this->player(7, 'Anna', ['teamid' => 3]);
        $this->player(8, 'Ben', ['teamid' => 4]);
        $this->team(3, 'Tigers', 7);
        $this->team(4, 'Lions', 8);
        $this->match(5, 8, 3, 4, 4, 1);
        // Ben changed it later; the oldest entry says who entered it.
        $this->old->insert('matches_edit_stats', ['id' => 1, 'match_id' => 5, 'userid' => 7]);
        $this->old->insert('matches_edit_stats', ['id' => 2, 'match_id' => 5, 'userid' => 8]);
        $this->match(6, 8, 4, 3, 0, 0);

        $this->import();

        $match = $this->entityManager->find(MatchEntity::class, 5);
        self::assertSame([MatchTypeEnum::OFFICIAL, 'Anna', '0:30'], [$match?->type, $match?->createdBy->username, $match?->duration->format('%h:%I')]);
        self::assertSame('2012-07-01T19:00:00+00:00', $match->timestamp->format('c'), 'summer time in Berlin');
        self::assertSame('2012-07-01T19:30:00+00:00', $match->createdAt->format('c'), 'its end: the old website kept nothing else');
        self::assertSame([['Tigers', 4], ['Lions', 1]], $this->sides($match));
        self::assertGreaterThan($match->results[0]->oldRating, $match->results[0]->newRating);
        self::assertSame('Ben', $this->entityManager->find(MatchEntity::class, 6)?->createdBy->username);
        self::assertStringContainsString('The last match was at 2012-07-01 19:00 UTC, which was 21:00 there.', $this->screen());
    }

    /** The script for game servers stored the end of a match, in UTC, under an account of its own. */
    public function testAMatchFromAGameServerStartsItsDurationBeforeTheStoredTime(): void
    {
        $this->player(7, 'Anna', ['teamid' => 3]);
        $this->player(8, 'Ben', ['teamid' => 4]);
        $this->player(9, 'AutoReport');
        $this->team(3, 'Tigers', 7);
        $this->team(4, 'Lions', 8);
        $this->match(5, 7, 3, 4, 4, 1, '2012-07-01 21:00:00');
        // Anna corrected it later, so the match names her; its history names the account.
        $this->old->insert('matches_edit_stats', ['id' => 1, 'match_id' => 5, 'userid' => 9]);
        $this->match(6, 7, 3, 4, 4, 1, '2012-07-01 21:00:00');

        $this->import(['--game-server-account' => '9']);

        $reported = $this->entityManager->find(MatchEntity::class, 5);
        self::assertSame('2012-07-01T20:30:00+00:00', $reported?->timestamp->format('c'));
        self::assertSame(['2012-07-01T21:00:00+00:00', 'AutoReport'], [$reported->createdAt->format('c'), $reported->createdBy->username]);
        self::assertSame('2012-07-01T19:00:00+00:00', $this->entityManager->find(MatchEntity::class, 6)?->timestamp->format('c'), 'entered by hand');
        // Its time says nothing about the time zone.
        self::assertStringContainsString('The last match entered by hand was at 2012-07-01 19:00 UTC, which was 21:00 there.', $this->screen());
    }

    /** A wrong number would leave every reported match at the wrong time, and nobody would notice. */
    public function testStopsWhenTheAccountForGameServersEnteredNoMatch(): void
    {
        $this->player(7, 'Anna', ['teamid' => 3]);
        $this->team(3, 'Tigers', 7);
        $this->match(5, 7, 3, 99, 4, 1);

        self::assertSame(Command::FAILURE, $this->runImport(options: ['--game-server-account' => '12']));

        self::assertStringContainsString('Account 12 entered no match', $this->screen());
        $this->assertNothingStored();
    }

    /** The old website deleted some accounts for good. Their number still stands with the matches. */
    public function testFindsTheMatchesOfAGameServerAccountThatIsGone(): void
    {
        $this->player(7, 'Anna', ['teamid' => 3]);
        $this->team(3, 'Tigers', 7);
        $this->match(5, 12, 3, 99, 4, 1, '2012-07-01 21:00:00');
        $this->match(6, 13, 3, 99, 4, 1, '2012-07-01 21:00:00');

        $this->import(['--game-server-account' => '12']);

        self::assertSame('2012-07-01T20:30:00+00:00', $this->entityManager->find(MatchEntity::class, 5)?->timestamp->format('c'));
        self::assertSame('2012-07-01T19:00:00+00:00', $this->entityManager->find(MatchEntity::class, 6)?->timestamp->format('c'), 'by another account that is gone');
    }

    /** No account has the number 0. It must not stand for every account that is gone. */
    public function testTheAccountZeroIsNotEveryAccountThatIsGone(): void
    {
        $this->player(7, 'Anna', ['teamid' => 3]);
        $this->team(3, 'Tigers', 7);
        $this->match(5, 12, 3, 99, 4, 1);

        self::assertSame(Command::FAILURE, $this->runImport(options: ['--game-server-account' => '0']));

        self::assertStringContainsString('Account 0 entered no match', $this->screen());
    }

    /** The old website deleted such rows for good, and the match with them would be lost for the other team, too. */
    public function testAMatchOfAMissingTeamKeepsItsRating(): void
    {
        $this->player(7, 'Anna', ['teamid' => 3]);
        $this->team(3, 'Tigers', 7);
        $this->match(5, 7, 3, 99, 4, 1);

        $this->import();

        $match = $this->entityManager->find(MatchEntity::class, 5);
        self::assertSame([['Tigers', 4], ['Deleted team 99', 1]], $this->sides($match));
        self::assertGreaterThan(0, $match->results[0]->newRating - $match->results[0]->oldRating);
        $gone = $this->entityManager->find(TeamEntity::class, 99);
        self::assertTrue($gone?->isDeactivated);
        self::assertSame('2012-07-01T19:00:00+00:00', $gone->created?->format('c'), 'its first match');
        self::assertStringContainsString('Teams that were missing: 1', $this->screen());
    }

    public function testAMessageComesOverWithItsCopies(): void
    {
        $this->player(7, 'Anna');
        $this->player(8, 'Ben');
        $this->player(9, 'Cleo');
        $this->message(11, 7, 'You &amp; me', 'Tonight? [b]Yes[/b]', [[7, 'outbox', 'read'], [8, 'inbox', 'read'], [9, 'inbox', 'new']]);
        $this->message(12, 8, 'Re: You &amp; me', 'OK', [[8, 'outbox', 'read'], [7, 'inbox', 'new', 11]]);

        $this->import();

        $message = $this->entityManager->find(MessageEntity::class, 11);
        self::assertSame(['Anna', 'You & me', 'Tonight? [b]Yes[/b]', false], [$message?->sender?->username, $message?->subject, $message?->content, $message?->isAutomatic]);
        self::assertSame('2012-07-01T19:00:00+00:00', $message->sentAt->format('c'));
        self::assertSame(['Ben', 'Cleo'], $message->addressedUsers->map(static fn(UserEntity $user): ?string => $user->username)->getValues());
        self::assertSame(11, $this->entityManager->find(MessageEntity::class, 12)?->parent?->id);
        self::assertSame([
            '11 7 outbox read 0', '11 8 inbox read 0', '11 9 inbox unread 0',
            '12 7 inbox unread 0', '12 8 outbox read 0',
        ], $this->copies());
        self::assertStringContainsString('Messages 2 2 0', $this->screen());
    }

    /** A message to one's own team: the old website kept two copies, here there is one. */
    public function testTheSenderHasOneCopy(): void
    {
        $this->player(7, 'Anna');
        $this->player(8, 'Ben');
        $this->message(11, 7, 'Hello', 'Team!', [[7, 'inbox', 'new'], [8, 'inbox', 'new'], [7, 'outbox', 'read']]);

        $this->import();

        self::assertSame(['11 7 outbox read 0', '11 8 inbox unread 0'], $this->copies());
    }

    public function testAnAnswerReachesASenderWhoDeletedTheirCopy(): void
    {
        $this->player(7, 'Anna');
        $this->player(8, 'Ben');
        $this->message(11, 7, 'Hello', 'Ben!', [[8, 'inbox', 'read']]);

        $this->import();

        self::assertSame(['11 7 outbox read 1', '11 8 inbox read 0'], $this->copies());
        $answer = new MessageEntity();
        static::getContainer()->get(MessageService::class)
            ->addressReply($answer, $this->entityManager->find(MessageEntity::class, 11), $this->entityManager->find(UserEntity::class, 8), false);
        self::assertSame(['Anna'], $answer->addressedUsers->map(static fn(UserEntity $user): ?string => $user->username)->getValues());
    }

    public function testAMessageOfTheWebsiteOrOfAMissingAuthorComesOver(): void
    {
        $this->player(8, 'Ben');
        $this->message(11, 0, 'Welcome', 'Hello Ben', [[8, 'inbox', 'new']]);
        $this->message(12, 99, 'Old friend', 'Hello Ben', [[8, 'inbox', 'read']]);

        $this->import();

        $welcome = $this->entityManager->find(MessageEntity::class, 11);
        self::assertNull($welcome?->sender);
        self::assertTrue($welcome->isAutomatic);
        $author = $this->entityManager->find(MessageEntity::class, 12)?->sender;
        self::assertSame(['Deleted player 99', UserStatusEnum::DELETED, null], [$author?->username, $author?->status, $author?->bzbbId]);
        self::assertSame(['11 8 inbox unread 0', '12 8 inbox read 0'], $this->copies(), 'none for an account nobody can log in with');
        self::assertStringContainsString('Players that were missing: 1', $this->screen());
    }

    public function testAMessageNobodyHasStaysOut(): void
    {
        $this->player(7, 'Anna');
        $this->player(8, 'Ben');
        $this->message(11, 7, 'Secret subject', 'Secret text', []);
        $this->message(12, 8, 'Re', 'Answer', [[7, 'inbox', 'read', 11]]);

        $this->import();

        self::assertSame([12], $this->stored('SELECT id FROM bzowl_message'));
        self::assertNull($this->entityManager->find(MessageEntity::class, 12)?->parent);
        self::assertStringNotContainsString('Secret', $this->report());
    }

    /** Players typed these addresses in themselves, so they can lead anywhere. */
    public function testPicturesComeFromAnyPublicAddress(): void
    {
        $this->player(7, 'Anna', ['teamid' => 3], ['logo_url' => 'http://192.0.79.1/anna.png']);
        $this->player(8, 'Ben', profile: ['logo_url' => 'http://127.0.0.1/admin.png']);
        $this->player(9, 'Cleo', profile: ['logo_url' => 'file:///etc/passwd']);
        $this->player(10, 'Dora', profile: ['logo_url' => 'http://192.0.79.1/page.png']);
        $this->player(11, 'Emil', profile: ['logo_url' => 'http://192.0.79.1/huge.png']);
        $this->player(12, 'Fred', profile: ['logo_url' => '']);
        $this->team(3, 'Tigers', 7, profile: ['logo_url' => 'http://192.0.79.1/tigers.png']);
        $this->web = [
            'http://192.0.79.1/anna.png' => new MockResponse(self::png()),
            'http://192.0.79.1/tigers.png' => new MockResponse(self::png()),
            'http://127.0.0.1/admin.png' => new MockResponse(self::png()),
            'http://192.0.79.1/page.png' => new MockResponse('<html>Not found</html>'),
            'http://192.0.79.1/huge.png' => new MockResponse([self::png(), ...array_fill(0, 3, str_repeat('x', 1024 * 1024))]),
        ];

        $this->import();

        self::assertSame([7], $this->stored('SELECT id FROM bzowl_user WHERE avatar_filename IS NOT NULL'));
        self::assertSame([3], $this->stored('SELECT id FROM bzowl_team WHERE avatar_filename IS NOT NULL'));
        self::assertCount(2, $this->storedPictures());
        self::assertStringContainsString('Pictures 6 2 4', $this->screen());
        self::assertStringContainsString('Ben: the address does not answer', $this->report());
        self::assertStringContainsString('Cleo: not a web address', $this->report());
        self::assertStringContainsString('Dora: not a JPEG, PNG, or WebP picture', $this->report());
        self::assertStringContainsString('Emil: larger than 2 MB', $this->report());
    }

    /** @return list<array{string, int}> */
    private function sides(?MatchEntity $match): array
    {
        return array_map(static fn(MatchResultEntity $side): array => [$side->sideName(), $side->score], $match?->results->toArray() ?? []);
    }

    /** @param list<array{0: int, 1: string, 2: string, 3?: int}> $copies player, folder, status, and the message it answers */
    private function message(int $id, int $author, string $subject, string $text, array $copies): void
    {
        $this->old->insert('pmsystem_msg_storage', ['id' => $id, 'author_id' => $author, 'subject' => $subject, 'timestamp' => '2012-07-01 21:00:00', 'message' => $text]);
        foreach ($copies as $copy) {
            $this->old->insert('pmsystem_msg_users', ['msgid' => $id, 'userid' => $copy[0], 'folder' => $copy[1], 'msg_status' => $copy[2], 'msg_replied_to_msgid' => $copy[3] ?? null]);
        }
    }

    /** @return list<string> message, player, folder, status, and whether it is deleted */
    private function copies(): array
    {
        return $this->stored("SELECT message_id || ' ' || user_id || ' ' || folder || ' ' || status || ' ' || is_deleted FROM bzowl_message_recipient ORDER BY message_id, user_id");
    }

    private function news(int $id, string $page, string $title, string $author, string $html, string $source = ''): void
    {
        $this->old->insert('newssystem', ['id' => $id, 'title' => $title, 'timestamp' => '2013-01-01 12:00:00', 'author' => $author, 'msg' => $html, 'raw_msg' => $source, 'page' => $page]);
    }

    private function page(string $path, string $title, string $html): void
    {
        $this->old->insert('cms_paths', ['request_path' => $path, 'title' => $title, 'addon' => 'staticPageEditor']);
        $this->old->insert('static_pages', ['author' => 1, 'page' => $path, 'content' => $html, 'raw_content' => $html, 'last_modified' => '2013-01-01 12:00:00']);
    }

    /** @param array<string, mixed> $values @param array<string, mixed> $profile */
    private function player(int $id, string $name, array $values = [], array $profile = []): void
    {
        $this->old->insert('users', ['id' => $id, 'name' => $name, 'external_id' => 'f' . $id, ...$values]);
        $this->old->insert('users_profile', ['userid' => $id, ...$profile]);
    }

    /** @param array<string, mixed> $overview @param array<string, mixed> $profile */
    private function team(int $id, string $name, int $leader, array $overview = [], array $profile = []): void
    {
        $this->old->insert('teams', ['id' => $id, 'name' => $name, 'leader_userid' => $leader]);
        $this->old->insert('teams_overview', ['teamid' => $id, ...$overview]);
        $this->old->insert('teams_profile', ['teamid' => $id, ...$profile]);
    }

    private function match(int $id, int $enteredBy, int $team1, int $team2, int $points1, int $points2, string $time = '2012-07-01 21:00:00'): void
    {
        $this->old->insert('matches', [
            'id' => $id, 'userid' => $enteredBy, 'timestamp' => $time,
            'team1_id' => $team1, 'team2_id' => $team2, 'team1_points' => $points1, 'team2_points' => $points2,
        ]);
    }
}
