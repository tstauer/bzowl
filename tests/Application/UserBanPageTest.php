<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\MessageEntity;
use App\Entity\TeamEntity;
use App\Entity\UserBanEntity;
use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use App\Repository\UserBanRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Banning a player from league matches, and lifting the ban early
 * (docs/domain/users.md "Bans").
 */
final class UserBanPageTest extends WebTestCase
{
    use ClockSensitiveTrait;

    private const string NOW = '2026-09-27 18:00:00 UTC';

    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        static::mockTime(self::NOW);
        $this->client = static::createClient();
        // One kernel across requests: the entities created below live only
        // inside the transaction rolled back on teardown.
        $this->client->disableReboot();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $connection = $this->entityManager->getConnection();
        if ($connection->getDatabasePlatform() instanceof SQLitePlatform) {
            $connection->executeStatement('PRAGMA foreign_keys = ON');
        }
        $this->entityManager->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
    }

    public function testAnAdminBansAPlayerForAWeekAndThePlayerGetsAMessage(): void
    {
        $admin = $this->persistAdmin();
        $player = $this->persistPlayer();
        $this->logInAs($admin);

        $this->ban($player, ['reason' => 'Left three official matches early.', 'length' => '1w']);

        self::assertResponseRedirects(sprintf('/users/%d/show?ban=placed', $player->id));
        $ban = $this->runningBan($player);
        self::assertSame('Left three official matches early.', $ban->reason);
        self::assertEquals(new DateTimeImmutable('2026-10-04 18:00:00 UTC'), $ban->endsAt);
        self::assertSame($admin->id, $ban->createdBy?->id);

        $message = $this->entityManager->getRepository(MessageEntity::class)->findOneBy(['subject' => 'You are banned from league matches']);
        self::assertNotNull($message);
        self::assertSame($admin->id, $message->sender?->id);
        self::assertSame(
            "You are banned from league matches until Sun, 4 Oct 2026, 18:00 UTC. Reason: Left three official matches early.\n"
            . 'You can still log in and stay on your team. Answer this message if you have questions.',
            $message->content,
        );

        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert--success', 'The ban is in place');
    }

    public function testUntilADateEndsWhenThatDayIsOver(): void
    {
        $player = $this->persistPlayer();
        $this->logInAs($this->persistAdmin());

        $this->ban($player, ['reason' => 'Abusive chat.', 'length' => 'date', 'lastDay' => '2026-10-25']);

        self::assertEquals(new DateTimeImmutable('2026-10-26 00:00:00 UTC'), $this->runningBan($player)->endsAt);
    }

    public function testWithoutAReasonOrALengthNothingIsSaved(): void
    {
        $player = $this->persistPlayer();
        $this->logInAs($this->persistAdmin());

        $crawler = $this->ban($player, ['reason' => '  ']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('Give a reason.', $this->fieldError($crawler, 'reason'));
        self::assertStringContainsString('Choose how long.', $crawler->filter('fieldset')->text());
        self::assertNull($this->runningBanOrNull($player));
    }

    public function testUntilADateNeedsADayFromToday(): void
    {
        $player = $this->persistPlayer();
        $this->logInAs($this->persistAdmin());

        $missing = $this->ban($player, ['reason' => 'Abusive chat.', 'length' => 'date']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('Choose the last day.', $this->fieldError($missing, 'lastDay'));

        $past = $this->ban($player, ['reason' => 'Abusive chat.', 'length' => 'date', 'lastDay' => '2026-09-26']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('It cannot be before today, 27 Sep 2026.', $this->fieldError($past, 'lastDay'));
        self::assertNull($this->runningBanOrNull($player));
    }

    public function testTheLastDayIsNotCalledOptional(): void
    {
        $this->logInAs($this->persistAdmin());

        $crawler = $this->client->request('GET', sprintf('/users/%d/ban', $this->persistPlayer()->id));

        // "Until a date" needs it, so the words under the field say when it counts.
        self::assertSame('Last day', $crawler->filter('label[for="user_ban_lastDay"]')->text());
        $field = $crawler->filter('#user_ban_lastDay');
        self::assertNull($field->attr('required'));
        self::assertStringStartsWith('Only with “Until a date”.', $crawler->filter('#' . $field->attr('aria-describedby'))->text());
    }

    public function testAPresetIgnoresADateThatWasTypedToo(): void
    {
        $player = $this->persistPlayer();
        $this->logInAs($this->persistAdmin());

        $this->ban($player, ['reason' => 'Abusive chat.', 'length' => '2w', 'lastDay' => '2026-09-01']);

        self::assertEquals(new DateTimeImmutable('2026-10-11 18:00:00 UTC'), $this->runningBan($player)->endsAt);
    }

    public function testNobodyBansThemself(): void
    {
        $admin = $this->persistAdmin();
        $this->logInAs($admin);

        $this->client->request('GET', sprintf('/users/%d/ban', $admin->id));

        self::assertResponseStatusCodeSame(403);
    }

    public function testAnAdminWithoutThePermissionCannotBan(): void
    {
        // Admins pass most checks; this one asks for the permission itself.
        $this->logInAs($this->persistAdmin(withBan: false));

        $this->client->request('GET', sprintf('/users/%d/ban', $this->persistPlayer()->id));

        self::assertResponseStatusCodeSame(403);
    }

    public function testAPlayerWithARunningBanIsNotBannedTwice(): void
    {
        $admin = $this->persistAdmin();
        $player = $this->persistPlayer();
        $this->logInAs($admin);
        $form = $this->client->request('GET', sprintf('/users/%d/ban', $player->id))->selectButton('Ban player')->form([
            'user_ban[reason]' => 'Abusive chat.',
            'user_ban[length]' => '1w',
        ]);

        // The same form sent twice, as two admins at once.
        $this->client->submit($form);
        $crawler = $this->client->submit($form);

        self::assertResponseStatusCodeSame(409);
        self::assertStringContainsString('A player has one ban at a time.', $crawler->filter('main')->text());
        self::assertCount(1, $this->entityManager->getRepository(UserBanEntity::class)->findBy(['user' => $player->id]));
    }

    public function testAnAdminLiftsABanEarly(): void
    {
        $admin = $this->persistAdmin();
        $player = $this->persistPlayer();
        $ban = new UserBanEntity($player, 'Abusive chat.', $admin, new DateTimeImmutable('2026-09-20 UTC'), null);
        $this->entityManager->persist($ban);
        $this->entityManager->flush();
        $this->logInAs($admin);

        $crawler = $this->client->request('GET', sprintf('/users/%d/ban/lift', $player->id));
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Abusive chat.', $crawler->filter('main')->text());
        $this->client->submit($crawler->selectButton('Lift ban')->form());

        self::assertResponseRedirects(sprintf('/users/%d/show?ban=lifted', $player->id));
        $this->entityManager->clear();
        $lifted = $this->entityManager->find(UserBanEntity::class, $ban->id);
        self::assertEquals(new DateTimeImmutable(self::NOW), $lifted->liftedAt);
        self::assertSame($admin->id, $lifted->liftedBy?->id);
    }

    public function testABanWithoutAnEndSaysSoInTheMessage(): void
    {
        $player = $this->persistPlayer();
        $this->logInAs($this->persistAdmin());

        $this->ban($player, ['reason' => 'Abusive chat.', 'length' => 'none']);

        $message = $this->entityManager->getRepository(MessageEntity::class)->findOneBy(['subject' => 'You are banned from league matches']);
        self::assertStringStartsWith('You are banned from league matches. The ban has no end. Reason: Abusive chat.', $message->content ?? '');
    }

    public function testThereIsNothingToLiftWithoutARunningBan(): void
    {
        $player = $this->persistPlayer();
        $this->logInAs($this->persistAdmin());

        $this->client->request('GET', sprintf('/users/%d/ban/lift', $player->id));

        self::assertResponseStatusCodeSame(404);
    }

    public function testAVisitorSeesTheReasonAndTheEndButNotTheHistory(): void
    {
        $admin = $this->persistAdmin();
        $player = $this->persistPlayer();
        $this->entityManager->persist(new UserBanEntity($player, 'Left three official matches early.', $admin,
            new DateTimeImmutable('2026-09-20 UTC'), new DateTimeImmutable('2026-10-26 00:00:00 UTC')));
        $this->entityManager->flush();

        $crawler = $this->client->request('GET', sprintf('/users/%d/show', $player->id));

        self::assertResponseIsSuccessful();
        $notice = $crawler->filter('.ban-notice');
        self::assertStringContainsString('Left three official matches early.', $notice->text());
        self::assertStringContainsString('Banned by the League Council.', $notice->text());
        self::assertStringNotContainsString($admin->username, $notice->text());
        self::assertSame('/bans', $notice->filter('a.nobr:contains("All bans")')->attr('href'), 'in one piece on a phone');
        // The reader's zone is applied in the browser, with the offset of the end day.
        self::assertSame('2026-10-26T00:00:00+00:00', $notice->filter('time')->attr('datetime'));
        // The line for the player alone is there for everyone, hidden; the browser shows it.
        self::assertNotNull($notice->filter('[data-controller="you-label"]')->attr('hidden'));
        self::assertCount(0, $crawler->filter('#player-bans-title'));
    }

    public function testAnEndedBanIsNotOnThePlayerPage(): void
    {
        $player = $this->persistPlayer();
        $this->entityManager->persist(new UserBanEntity($player, 'Abusive chat.', null,
            new DateTimeImmutable('2026-09-01 UTC'), new DateTimeImmutable('2026-09-15 00:00:00 UTC')));
        $this->entityManager->flush();

        $crawler = $this->client->request('GET', sprintf('/users/%d/show', $player->id));

        self::assertCount(0, $crawler->filter('.ban-notice'));
    }

    public function testAnAdminSeesTheHistoryWithTheNames(): void
    {
        $admin = $this->persistAdmin();
        $admin->username = 'xX_NightmarePaintballTank_Xx';
        $player = $this->persistPlayer();
        $old = new UserBanEntity($player, 'Banned on the old website.', null, null, null);
        $old->lift($admin, new DateTimeImmutable('2026-02-02 UTC'));
        $this->entityManager->persist($old);
        $this->entityManager->persist(new UserBanEntity($player, 'Abusive chat.', $admin,
            new DateTimeImmutable('2026-09-20 UTC'), null));
        $this->entityManager->flush();
        $this->logInAs($admin);

        $crawler = $this->client->request('GET', sprintf('/users/%d/show', $player->id));

        $history = $crawler->filter('.ban-history .ban');
        self::assertCount(2, $history);
        self::assertStringContainsString('Running', $history->eq(0)->text());
        self::assertStringContainsString('Banned by ' . $admin->username, $history->eq(0)->text());
        self::assertSame(sprintf('/users/%d/ban/lift', $player->id), $history->eq(0)->selectLink('Lift ban')->attr('href'));
        self::assertStringContainsString('Lifted early', $history->eq(1)->text());
        self::assertStringContainsString('From the old website; lifted by ' . $admin->username, $history->eq(1)->text());
        self::assertSame(2, substr_count($history->eq(0)->html() . $history->eq(1)->html(), 'Paintball<wbr></wbr>Tank'), 'a long callsign breaks at its seams');
        // One ban at a time: no "Ban player" while one runs.
        self::assertCount(0, $crawler->selectLink('Ban player'));
        self::assertCount(1, $crawler->filter('.page-section--text > * > #player-bans-title'), 'text, so no wider than a text');
    }

    public function testEachLengthIsAButtonWithItsTextInOneLine(): void
    {
        $this->logInAs($this->persistAdmin());

        $crawler = $this->client->request('GET', sprintf('/users/%d/ban', $this->persistPlayer()->id));

        // The focus frame goes around this line (tests/e2e/daylight_pages.spec.ts).
        self::assertCount(6, $crawler->filter('.ban-lengths > .form-check > .form-radio + .form-label'));
    }

    public function testTheFormIsAsWideAsLiftingTheBan(): void
    {
        $this->logInAs($this->persistAdmin());

        $crawler = $this->client->request('GET', sprintf('/users/%d/ban', $this->persistPlayer()->id));

        self::assertCount(1, $crawler->filter('main > .confirm > .card form[name="user_ban"]'));
    }

    public function testASentenceForTheEndWaitsForTheBrowser(): void
    {
        $this->logInAs($this->persistAdmin());

        $crawler = $this->client->request('GET', sprintf('/users/%d/ban', $this->persistPlayer()->id));

        // The browser fills it in (tests/e2e/ban_end.spec.ts has the same markup).
        $group = $crawler->filter('fieldset[data-controller="ban-end"][data-action="input->ban-end#choose"]');
        self::assertCount(6, $group->filter('input[type="radio"]'));
        self::assertCount(1, $group->filter('input[type="date"][min="2026-09-27"]'));
        $sentences = $group->filter('.ban-end[aria-hidden="true"] > p[hidden]');
        self::assertSame(['The ban ends .', 'The ban has no end.'], $sentences->each(static fn(Crawler $line): string => $line->text()));
        self::assertCount(1, $sentences->eq(0)->filter('[data-ban-end-target="ends"] > strong[data-ban-end-target="end"]'));
        self::assertSame('noEnd', $sentences->eq(1)->attr('data-ban-end-target'));
        self::assertSame('', $group->filter('.visually-hidden[role="status"][data-ban-end-target="status"]')->text());
    }

    /** "They stay on their team" was said of a player without one, too. */
    public function testOnlyAPlayerOnATeamStaysOnIt(): void
    {
        $this->logInAs($this->persistAdmin());
        $player = $this->persistPlayer();
        $says = fn(): array => $this->client->request('GET', sprintf('/users/%d/ban', $player->id))->filter('.confirm__list li')
            ->each(static fn(Crawler $line): string => trim($line->text()));

        self::assertContains('They can still log in.', $says());
        self::assertNotContains('They stay on their team and can still log in.', $says());

        // A request leaves the entities of the one before behind.
        $player = $this->entityManager->find(UserEntity::class, $player->id);
        self::assertNotNull($player);
        $player->team = $this->entityManager->getRepository(TeamEntity::class)->findOneBy([]);
        self::assertNotNull($player->team);
        $this->entityManager->flush();
        self::assertContains('They stay on their team and can still log in.', $says());
        self::assertNotContains('They can still log in.', $says());
    }

    public function testAnAdminCanBanFromThePlayerPage(): void
    {
        $player = $this->persistPlayer();
        $this->logInAs($this->persistAdmin());

        $crawler = $this->client->request('GET', sprintf('/users/%d/show', $player->id));

        self::assertSame(sprintf('/users/%d/ban', $player->id), $crawler->selectLink('Ban player')->attr('href'));
    }

    /** @param array<string, string> $fields */
    private function ban(UserEntity $player, array $fields): Crawler
    {
        $crawler = $this->client->request('GET', sprintf('/users/%d/ban', $player->id));
        self::assertResponseIsSuccessful();
        $form = $crawler->selectButton('Ban player')->form();
        foreach ($fields as $name => $value) {
            $form['user_ban[' . $name . ']'] = $value;
        }

        return $this->client->submit($form);
    }

    private function fieldError(Crawler $crawler, string $field): string
    {
        $describedBy = $crawler->filter(sprintf('[name="user_ban[%s]"]', $field))->attr('aria-describedby') ?? '';
        $errorId = explode(' ', $describedBy)[0];

        return trim($crawler->filter('#' . $errorId)->text());
    }

    private function runningBan(UserEntity $player): UserBanEntity
    {
        $ban = $this->runningBanOrNull($player);
        self::assertNotNull($ban, 'a running ban');

        return $ban;
    }

    private function runningBanOrNull(UserEntity $player): ?UserBanEntity
    {
        $this->entityManager->clear();
        $player = $this->entityManager->find(UserEntity::class, $player->id);

        return static::getContainer()->get(UserBanRepository::class)
            ->findRunningByUsers([$player], new DateTimeImmutable(self::NOW))[$player->id] ?? null;
    }

    private function persistAdmin(bool $withBan = true): UserEntity
    {
        $admin = $this->persistPlayer();
        $admin->setRoles([PermissionEnum::ROLE_USER->value, PermissionEnum::ROLE_ADMIN->value]);
        $admin->setPermissions(array_filter([
            PermissionEnum::USER_VIEW->value,
            PermissionEnum::MESSAGE_VIEW->value,
            $withBan ? PermissionEnum::USER_BAN->value : null,
        ]));
        $this->entityManager->flush();

        return $admin;
    }

    private function persistPlayer(): UserEntity
    {
        $player = new UserEntity();
        $player->username = 'ban-page-' . bin2hex(random_bytes(4));
        $this->entityManager->persist($player);
        $this->entityManager->flush();

        return $player;
    }

    private function logInAs(UserEntity $user): void
    {
        $this->client->request('GET', '/login/test/' . $user->username);
        self::assertResponseRedirects('/');
    }
}
