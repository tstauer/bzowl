<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\MatchEntity;
use App\Entity\MatchResultEntity;
use App\Entity\UserEntity;
use App\Enum\MatchTypeEnum;
use App\Repository\TeamRepository;
use App\Repository\UserRepository;
use DateInterval;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Back on the match list after deleting a match, the admin who deleted it
 * reads which match it was and when it was played; that later ratings were
 * recalculated only when it was rated (design/daylight "Matches: a notice
 * after deleting a match"). Nothing in the database records a deletion, so
 * the redirect carries a signed hint, and the notice loads in a private
 * frame: the list stays the same for every viewer.
 */
final class MatchDeletedNoticeTest extends WebTestCase
{
    use ClockSensitiveTrait;

    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->entityManager->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
    }

    public function testPageLinksLeaveTheHintBehind(): void
    {
        $this->logInAs('admin1');

        $page = $this->client->request('GET', '/matches?_hash=abc&at=1&by=1&deleted=1&played=1&rated=1');

        $links = $page->filter('nav.pagination a')->each(static fn(Crawler $a): string => (string) $a->attr('href'));
        self::assertNotEmpty($links, 'the fixtures fill several pages');
        foreach ($links as $link) {
            self::assertMatchesRegularExpression('~^/matches\?page=\d+$~', $link, 'a page link would show the notice again');
        }
    }

    public function testTheAdminWhoDeletedAMatchIsToldOnTheMatchList(): void
    {
        [$match, $admin] = $this->deleteAMatch(MatchTypeEnum::OFFICIAL, 2);

        $location = (string) $this->client->getResponse()->headers->get('Location');
        self::assertMatchesRegularExpression(
            sprintf('~^/matches\?_hash=[^&]+&at=\d+&by=%d&deleted=%d&played=%d&rated=1$~', $admin->id, $match['id'], $match['played']),
            $location,
        );
        $page = $this->client->followRedirect();
        $frame = $page->filter('turbo-frame#match-deleted');
        self::assertCount(1, $frame);
        self::assertSame('status', $frame->attr('role'), 'a live region before the notice arrives');
        self::assertSame('', trim($frame->html()), 'the page itself holds no per-viewer text');
        self::assertSame('/matches/deleted-notice?' . parse_url($location, PHP_URL_QUERY), $frame->attr('src'));

        $notice = $this->client->request('GET', (string) $frame->attr('src'));

        self::assertResponseIsSuccessful();
        self::assertSame(sprintf('Match #%d was deleted', $match['id']), $notice->filter('.alert--success .alert__title')->text());
        self::assertSame(
            'It was played on Fri 1 Jan 2027, 12:00 UTC. The ratings of all later matches were recalculated.',
            $notice->filter('.alert__body p')->eq(1)->text(),
        );
        self::assertNull($notice->filter('.alert')->attr('role'), 'the frame is the live region, not the notice');
        self::assertSame('2027-01-01T12:00:00+00:00', $notice->filter('.nobr time')->attr('datetime'));
        self::assertCount(0, $notice->filter('.alert a, .alert button'), 'no teams, no score, no undo');
    }

    public function testTheNoticeIsPrivateAndNeverStored(): void
    {
        $this->deleteAMatch(MatchTypeEnum::OFFICIAL, 2);

        $this->requestNotice();

        $cacheControl = (string) $this->client->getResponse()->headers->get('Cache-Control');
        self::assertStringContainsString('private', $cacheControl);
        self::assertStringContainsString('no-store', $cacheControl);
    }

    public function testTheNoticeLeavesBeforeTurboKeepsThePage(): void
    {
        $this->deleteAMatch(MatchTypeEnum::OFFICIAL, 2);

        // Back to the list later would otherwise show it again from the snapshot.
        self::assertNotNull($this->requestNotice()->filter('.alert')->attr('data-turbo-temporary'));
    }

    public function testAFunMatchSaysOnlyWhenItWasPlayed(): void
    {
        $this->deleteAMatch(MatchTypeEnum::FUN, 2);

        self::assertSame('It was played on Fri 1 Jan 2027, 12:00 UTC.', $this->requestNotice()->filter('.alert__body p')->eq(1)->text());
    }

    public function testAnOfficialMatchOfThreeTeamsIsNotRatedEither(): void
    {
        $this->deleteAMatch(MatchTypeEnum::OFFICIAL, 3);

        self::assertSame('It was played on Fri 1 Jan 2027, 12:00 UTC.', $this->requestNotice()->filter('.alert__body p')->eq(1)->text());
    }

    public function testAnotherViewerGetsAnEmptyFrame(): void
    {
        $this->deleteAMatch(MatchTypeEnum::OFFICIAL, 2);
        $src = $this->noticeSrc();
        $this->logInAs('referee1');

        $this->client->request('GET', $src);

        $this->assertNothingToSay();
    }

    public function testATamperedHintGetsAnEmptyFrame(): void
    {
        [$match] = $this->deleteAMatch(MatchTypeEnum::OFFICIAL, 2);

        $this->client->request('GET', str_replace('deleted=' . $match['id'], 'deleted=' . ($match['id'] + 1), $this->noticeSrc()));

        $this->assertNothingToSay();
    }

    public function testTheNoticeStillShowsAfterFourteenMinutes(): void
    {
        $this->deleteAMatch(MatchTypeEnum::OFFICIAL, 2);
        $src = $this->noticeSrc();
        static::mockTime('+14 minutes');

        $notice = $this->client->request('GET', $src);

        self::assertCount(1, $notice->filter('.alert--success'));
    }

    public function testTheNoticeEndsAfterFifteenMinutes(): void
    {
        $this->deleteAMatch(MatchTypeEnum::OFFICIAL, 2);
        $src = $this->noticeSrc();
        static::mockTime('+15 minutes');

        $this->client->request('GET', $src);

        $this->assertNothingToSay();
    }

    public function testAHintWithAFieldMissingLoadsNoFrame(): void
    {
        $this->logInAs('admin1');

        $page = $this->client->request('GET', '/matches?_hash=abc&at=1&by=1&deleted=1&played=1&rated=');

        self::assertCount(0, $page->filter('turbo-frame#match-deleted'));
    }

    public function testTheListWithoutADeletionHasNoFrame(): void
    {
        $this->logInAs('admin1');

        $page = $this->client->request('GET', '/matches');

        self::assertCount(0, $page->filter('turbo-frame#match-deleted'));
    }

    /**
     * Deletes a new match as admin1 through the delete page.
     *
     * @return array{array{id: int, played: int}, UserEntity}
     */
    private function deleteAMatch(MatchTypeEnum $type, int $teams): array
    {
        $admin = $this->persona('admin1');
        $match = new MatchEntity($this->persona('referee1'));
        $match->timestamp = new DateTimeImmutable('2027-01-01 12:00:00');
        $match->duration = new DateInterval('PT30M');
        $match->type = $type;
        foreach (static::getContainer()->get(TeamRepository::class)->findBy([], ['id' => 'ASC'], $teams) as $score => $team) {
            $result = new MatchResultEntity();
            $result->team = $team;
            $result->score = $score;
            $match->addResult($result);
        }
        $this->entityManager->persist($match);
        $this->entityManager->flush();
        $deleted = ['id' => (int) $match->id, 'played' => $match->timestamp->getTimestamp()];

        $this->logInAs('admin1');
        $form = $this->client->request('GET', sprintf('/matches/%d/delete', $deleted['id']))->filter('form[name="match_delete"]')->form();
        $this->client->submit($form);

        return [$deleted, $admin];
    }

    private function noticeSrc(): string
    {
        return (string) $this->client->followRedirect()->filter('turbo-frame#match-deleted')->attr('src');
    }

    private function requestNotice(): Crawler
    {
        $notice = $this->client->request('GET', $this->noticeSrc());
        self::assertResponseIsSuccessful();

        return $notice;
    }

    private function assertNothingToSay(): void
    {
        self::assertResponseIsSuccessful();
        $frame = $this->client->getCrawler()->filter('turbo-frame#match-deleted');
        self::assertCount(1, $frame, 'the frame answers, so the page keeps it');
        self::assertSame('', trim($frame->html()));
    }

    private function persona(string $username): UserEntity
    {
        $user = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => $username]);
        self::assertNotNull($user, sprintf('The test database must contain the fixture persona "%s" (DefaultUsersStory).', $username));

        return $user;
    }

    private function logInAs(string $username): void
    {
        $this->client->request('GET', '/login/test/' . $username);
        self::assertResponseRedirects('/');
    }
}
