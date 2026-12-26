<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\MatchEntity;
use App\Entity\MatchResultEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Repository\UserRepository;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The rating list folded under the team page's rating line, in pages the
 * reader chooses the size of (docs/design/daylight.md "Rating ledger pages").
 */
final class TeamLedgerPageTest extends WebTestCase
{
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

    public function testUpToTwentyMatchesNeedNoChoice(): void
    {
        $details = $this->ledger($this->teamWithMatches(20));

        self::assertCount(20, $details->filter('.ledger tbody tr'));
        self::assertCount(0, $details->filter('form, nav'));
        self::assertNull($details->attr('open'));
    }

    public function testAboveTwentyTheReaderChoosesAndTheDefaultShowsHundred(): void
    {
        $details = $this->ledger($this->teamWithMatches(21));

        self::assertStringEndsWith('(21)', trim($details->filter('summary')->text()));
        self::assertNull($details->attr('open'), 'closed until somebody chooses');
        $form = $details->filter('form');
        self::assertSame('Rows per page', trim($form->filter('label')->text()));
        self::assertSame(['20', '50', '100'], $form->filter('option')->each(static fn (Crawler $o): string => trim($o->text())));
        self::assertSame('100', $form->filter('option[selected]')->text());
        self::assertSame('off', $form->filter('select')->attr('autocomplete'), 'Firefox brings back an old choice otherwise');
        self::assertCount(1, $details->filter('noscript'));
        self::assertCount(0, $details->filter('turbo-frame form'), 'the choice stays while the list loads');
        self::assertCount(21, $details->filter('turbo-frame#team-ledger .ledger tbody tr'));
        self::assertCount(0, $details->filter('nav'));
    }

    public function testAChoiceInTheAddressOpensTheFoldAndPagesTheList(): void
    {
        $team = $this->teamWithMatches(45);

        $details = $this->ledger($team, '?sort=no-asc&ledger_rows=20&ledger_page=3');

        self::assertNotNull($details->attr('open'));
        self::assertSame('20', $details->filter('option[selected]')->text());
        self::assertStringEndsWith('(45)', trim($details->filter('summary')->text()), 'all matches, not the rows shown');
        // Most recently played first: the last page ends with the first match.
        self::assertSame(['1205', '1204', '1203', '1202', '1201'], $details->filter('.ledger tbody .ledger__after')->each(static fn (Crawler $c): string => trim($c->text())));
        self::assertSame('Matches 41 to 45 of 45', $details->filter('[data-ledger-pages-status]')->attr('data-ledger-pages-status'));
        $pages = $details->filter('nav[aria-label="Pages of the rating changes"]');
        $link = $pages->filter('a[rel="prev"]');
        self::assertSame('team-ledger', $link->attr('data-turbo-frame'));
        $href = (string) $link->attr('href');
        self::assertStringEndsWith('#team-ledger', $href);
        parse_str((string) parse_url($href, PHP_URL_QUERY), $query);
        self::assertEquals(['sort' => 'no-asc', 'ledger_rows' => '20', 'ledger_page' => '2'], $query);
        // The match list above keeps its own page.
        self::assertSame('Matches 1 to 10 of 45', trim($this->client->getCrawler()->filter('#team-matches .pagination__status')->text()));
    }

    #[DataProvider('otherValues')]
    public function testAnyOtherNumberOfRowsGivesHundred(string $value): void
    {
        $details = $this->ledger($this->teamWithMatches(21), '?ledger_rows=' . $value);

        self::assertSame('100', $details->filter('option[selected]')->text());
        self::assertCount(21, $details->filter('.ledger tbody tr'));
    }

    /** @return iterable<string, array{string}> */
    public static function otherValues(): iterable
    {
        yield 'too many' => ['1000'];
        yield 'none' => ['0'];
        yield 'no number' => ['all'];
        yield 'empty' => [''];
    }

    public function testAPagePastTheEndIsNotFound(): void
    {
        $team = $this->teamWithMatches(21);

        $this->client->request('GET', sprintf('/teams/%d/show?ledger_rows=20&ledger_page=3', $team->id));
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', sprintf('/teams/%d/show?ledger_page=0', $team->id));
        self::assertResponseStatusCodeSame(404);
    }

    private function ledger(TeamEntity $team, string $query = ''): Crawler
    {
        $crawler = $this->client->request('GET', sprintf('/teams/%d/show%s', $team->id, $query));
        self::assertResponseIsSuccessful();

        return $crawler->filter('details.team-rating__details');
    }

    /** A team whose matches lead from 1201 up by one each, a day apart. */
    private function teamWithMatches(int $count): TeamEntity
    {
        $captain = new UserEntity();
        $captain->username = 'ledger-' . bin2hex(random_bytes(4));
        $this->entityManager->persist($captain);
        $team = new TeamEntity($captain);
        $team->name = 'ledger-' . bin2hex(random_bytes(4));
        $this->entityManager->persist($team);
        $referee = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => 'referee1']);
        for ($i = 1; $i <= $count; ++$i) {
            $match = new MatchEntity($referee);
            $match->timestamp = new DateTimeImmutable(sprintf('-%d days', $count + 1 - $i));
            $result = new MatchResultEntity();
            $result->team = $team;
            $result->oldRating = 1199 + $i;
            $result->newRating = 1200 + $i;
            $match->addResult($result);
            $this->entityManager->persist($match);
        }
        $this->entityManager->flush();

        return $team;
    }
}
