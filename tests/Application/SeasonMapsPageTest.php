<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\MapAliasEntity;
use App\Entity\MatchEntity;
use App\Entity\MatchResultEntity;
use App\Enum\MatchTypeEnum;
use App\Enum\PermissionEnum;
use App\Repository\TeamRepository;
use App\Repository\UserRepository;
use App\Service\Season;
use DateInterval;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/** Which maps were played in a season (docs/domain/seasons.md). */
final class SeasonMapsPageTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->entityManager->beginTransaction();
        // The demo matches have maps of their own.
        $this->entityManager->createQuery('UPDATE ' . MatchEntity::class . ' m SET m.map = NULL')->execute();
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
    }

    public function testAVisitorSeesTheMapsOfTheSeason(): void
    {
        $this->play('hix');
        $this->play('hix', MatchTypeEnum::FUN);
        $this->play('Pillbox');
        $this->play('Another season', season: Season::containing(new DateTimeImmutable())->previous());

        $page = $this->client->request('GET', '/seasons');

        self::assertResponseIsSuccessful();
        self::assertSame([['1', 'hix', '1', '1', '2'], ['2', 'Pillbox', '1', '0', '1']], $this->rows($page));
        self::assertSame(
            ['Season in numbers', 'Most played maps', 'Most active players'],
            array_slice($page->filter('main h2')->each(static fn(Crawler $title): string => $title->text()), 1, 3),
        );
    }

    /** tests/e2e/season_maps.spec.ts builds this table in the page, with more maps and longer names than the development data has. */
    public function testTheTableHasTheMarkupOfARanking(): void
    {
        $this->play('hix');

        $section = $this->client->request('GET', '/seasons')->filter('section[aria-labelledby="season-maps-title"]');

        self::assertSame('Most played maps', $section->filter('h2#season-maps-title')->text());
        $table = $section->filter('.table-wrapper[data-controller="scroll-region"] > table.table.table--ranking.season-maps');
        self::assertSame('Most played maps', $table->filter('caption.visually-hidden')->text());
        self::assertSame(
            [['col', 'col-rank', '#'], ['col', '', 'Map'], ['col', 'col-num col-wide', 'Official'], ['col', 'col-num col-wide', 'Fun'], ['col', 'col-num', 'Matches']],
            $table->filter('thead th')->each(static fn(Crawler $head): array => [(string) $head->attr('scope'), (string) $head->attr('class'), $head->text()]),
        );
        self::assertSame('Position', $table->filter('thead abbr')->attr('title'));
        self::assertSame('hix', $table->filter('tbody th.col-name[scope="row"] > a > bdi')->text());
        self::assertSame('1 official · 0 fun', $table->filter('tbody th.col-name > .row-meta')->text());
    }

    public function testWithoutAnyMapThereIsNoSection(): void
    {
        $this->play(null);

        $page = $this->client->request('GET', '/seasons');

        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('Most played maps', $page->html());
        self::assertCount(0, $page->filter('.season-maps'));
    }

    public function testANameIsText(): void
    {
        $this->play('<b>hix</b>');

        $page = $this->client->request('GET', '/seasons');

        self::assertSame('<b>hix</b>', $page->filter('.season-maps bdi')->text());
        self::assertCount(0, $page->filter('.season-maps b'));
    }

    public function testARuleCountsTwoNamesAsOneUntilItIsTakenBack(): void
    {
        $this->play('hix-2026');
        $this->play('hix');
        $this->entityManager->persist($rule = new MapAliasEntity('hix-2026', 'hix'));
        $this->entityManager->flush();
        self::assertSame([['1', 'hix', '2', '0', '2']], $this->rows($this->client->request('GET', '/seasons')));

        $this->entityManager->remove($rule);
        $this->entityManager->flush();

        self::assertSame([['1', 'hix', '1', '0', '1'], ['1', 'hix-2026', '1', '0', '1']], $this->rows($this->client->request('GET', '/seasons')));
    }

    public function testANameLeadsToTheMatchesTheRowCounts(): void
    {
        $this->play('HiX');
        $this->play('hix', MatchTypeEnum::FUN);
        $this->play('hix-2026');
        $this->play('Pillbox');
        $this->play('hix', season: Season::containing(new DateTimeImmutable())->previous());
        $this->entityManager->persist(new MapAliasEntity('hix-2026', 'hix'));
        $this->entityManager->flush();
        $season = Season::containing(new DateTimeImmutable())->slug();

        $page = $this->client->request('GET', '/seasons');
        self::assertSame(['/matches?map=hix&when=' . $season, '/matches?map=Pillbox&when=' . $season], $page->filter('.season-maps a')->each(static fn(Crawler $link): string => (string) $link->attr('href')));

        self::assertSame([['1', 'hix', '2', '1', '3'], ['2', 'Pillbox', '1', '0', '1']], $this->rows($page));
        $found = $this->client->click($page->filter('.season-maps a')->first()->link());
        self::assertStringStartsWith('Matches on hix in ', $found->filter('#matches-found-title')->text());
        self::assertStringStartsWith('3 matches found', $found->filter('#matches-found')->text());
    }

    public function testWithoutTheRightToSeeMatchesANameIsNoLink(): void
    {
        $this->play('hix');
        $viewer = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => 'player1']);
        $this->client->loginUser($viewer->setPermissions([PermissionEnum::SEASON_VIEW->value]));

        $page = $this->client->request('GET', '/seasons');

        self::assertSame('hix', $page->filter('.season-maps th > bdi')->text());
        self::assertCount(0, $page->filter('.season-maps a'));
    }

    /** @return list<list<string>> position, map, official, fun, matches */
    private function rows(Crawler $page): array
    {
        return $page->filter('.season-maps tbody tr')->each(static fn(Crawler $row): array => [
            $row->filter('.col-rank')->text(),
            $row->filter('th bdi')->text(),
            ...$row->filter('.col-num')->each(static fn(Crawler $cell): string => $cell->text()),
        ]);
    }

    private function play(?string $map, MatchTypeEnum $type = MatchTypeEnum::OFFICIAL, ?Season $season = null): void
    {
        $match = new MatchEntity(static::getContainer()->get(UserRepository::class)->findOneBy(['username' => 'referee1']));
        $match->timestamp = ($season ?? Season::containing(new DateTimeImmutable()))->startsAt;
        $match->duration = new DateInterval('PT30M');
        $match->type = $type;
        $match->map = $map;
        foreach (static::getContainer()->get(TeamRepository::class)->findBy([], ['id' => 'ASC'], 2) as $team) {
            $result = new MatchResultEntity();
            $result->team = $team;
            $match->addResult($result);
        }
        $this->entityManager->persist($match);
        $this->entityManager->flush();
    }
}
