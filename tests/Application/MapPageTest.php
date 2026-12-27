<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\MapAliasEntity;
use App\Entity\MatchEntity;
use App\Entity\MatchResultEntity;
use App\Repository\TeamRepository;
use App\Repository\UserRepository;
use DateInterval;
use DateTimeImmutable;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/** Referees let one name of a map count as another (docs/domain/matches.md, "Two names for one map"). */
final class MapPageTest extends WebTestCase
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

    public function testWithoutMapsThePageSaysSo(): void
    {
        $page = $this->maps();

        self::assertSame('No maps yet. A map appears here once a match names it.', $page->filter('.page-empty')->text());
        self::assertCount(0, $page->filter('table'));
    }

    public function testASingleMapHasNothingToCountAs(): void
    {
        $this->play('hix');

        self::assertSame([['hix', '', '1', []]], $this->rows($this->maps()));
    }

    public function testARefereeLetsAMapCountAsAnotherAndTakesItBack(): void
    {
        $match = $this->play('hix-2026');
        $this->play('hix-2026');
        $this->play('hix');
        $this->play('Pillbox');
        $page = $this->maps();
        self::assertSame([
            ['hix', '', '1', ['Count as…: hix']],
            ['hix-2026', '', '2', ['Count as…: hix-2026']],
            ['Pillbox', '', '1', ['Count as…: Pillbox']],
        ], $this->rows($page));

        $page = $this->client->click($page->filter('td a[aria-label="Count as…: hix-2026"]')->link());
        self::assertPageTitleSame('Count hix-2026 as another map · BZOWL');
        self::assertSame(['Choose a map', 'hix', 'Pillbox'], $page->filter('#map_count_as_map option')->each(static fn(Crawler $option): string => $option->text()));
        self::assertSame('Its 2 matches and all new ones will show the map you choose. To undo this, choose “Count separately” on the Maps page.', $page->filter('.form-help')->text());
        $form = $page->selectButton('Save changes')->form();
        $form['map_count_as[map]'] = 'hix';
        $this->client->submit($form);
        self::assertResponseRedirects('/matches/maps');
        $page = $this->client->followRedirect();

        self::assertSame('hix-2026 now counts as hix.', $page->filter('.alert--success')->text());
        self::assertSame([
            ['hix', 'Includes hix-2026', '3', ['Count as…: hix']],
            ['hix-2026', 'Counts as hix', '2', ['Count separately: hix-2026']],
            ['Pillbox', '', '1', ['Count as…: Pillbox']],
        ], $this->rows($page));
        self::assertSame('Map: hix', $this->client->request('GET', sprintf('/matches/%d/show', $match->id))->filter('.match-head__map')->text());

        $this->client->submit($this->maps()->filter('td button[aria-label="Count separately: hix-2026"]')->form());
        self::assertResponseRedirects('/matches/maps');
        self::assertSame('hix-2026 counts separately again.', $this->client->followRedirect()->filter('.alert--success')->text());
        self::assertSame('Map: hix-2026', $this->client->request('GET', sprintf('/matches/%d/show', $match->id))->filter('.match-head__map')->text());
    }

    public function testRulesInARowAndTakingBackTheSecondOne(): void
    {
        $this->play('hix-2026');
        $this->play('hix');
        $this->play('Pillbox');
        $this->countAs('hix-2026', 'hix');
        $second = $this->countAs('hix', 'Pillbox')->id;
        self::assertSame([
            ['hix', 'Counts as Pillbox', '1', ['Count separately: hix']],
            ['hix-2026', 'Counts as Pillbox', '1', ['Count separately: hix-2026']],
            ['Pillbox', 'Includes hix and hix-2026', '3', []],
        ], $this->rows($this->maps()));

        $this->entityManager->remove($this->entityManager->find(MapAliasEntity::class, $second));
        $this->entityManager->flush();

        self::assertSame(['Includes hix-2026', 'Counts as hix', ''], array_column($this->rows($this->maps()), 1));
    }

    /** An import brings such names, and nobody could take the rule back otherwise. */
    public function testANameWithoutMatchesIsListed(): void
    {
        $this->play('hix');
        $this->countAs('hix-old', 'Hix');

        self::assertSame([
            ['hix', 'Includes hix-old', '1', []],
            ['hix-old', 'Counts as hix', '0', ['Count separately: hix-old']],
        ], $this->rows($this->maps()));
    }

    public function testNoMapChosenIsAskedFor(): void
    {
        $this->play('hix-2026');
        $this->play('hix');
        $this->logInAs('referee1');

        $page = $this->client->submit($this->client->request('GET', '/matches/maps/count-as?map=hix-2026')->selectButton('Save changes')->form());

        self::assertResponseStatusCodeSame(422);
        self::assertSame('Choose a map.', trim($page->filter('.form-section .form-error')->text()));
    }

    /** Somebody else was faster, or the link is old: the list says how it stands. */
    public function testAMapThatCountsAsAnotherAlreadyLeadsBackToTheList(): void
    {
        $this->play('hix-2026');
        $this->play('hix');
        $this->countAs('hix-2026', 'hix');
        $this->logInAs('referee1');

        $this->client->request('GET', '/matches/maps/count-as?map=hix-2026');

        self::assertResponseRedirects('/matches/maps');
    }

    public function testAnUnknownMapIsNotFound(): void
    {
        $this->logInAs('referee1');

        $this->client->request('GET', '/matches/maps/count-as?map=nowhere');

        self::assertResponseStatusCodeSame(404);
    }

    #[TestWith(['GET', '/matches/maps'])]
    #[TestWith(['GET', '/matches/maps/count-as?map=hix'])]
    #[TestWith(['POST', '/matches/maps/%d/count-separately'])]
    public function testPlayersStayOut(string $method, string $path): void
    {
        $rule = $this->countAs('hix-2026', 'hix');
        $this->logInAs('player1');

        $this->client->request($method, str_replace('%d', (string) $rule->id, $path));

        self::assertResponseStatusCodeSame(403);
        self::assertCount(0, $this->client->request('GET', '/matches')->filter('.account-menu a[href="/matches/maps"]'));
    }

    public function testTheAccountMenuLeadsRefereesThere(): void
    {
        $this->logInAs('referee1');

        self::assertSame('Maps', $this->client->request('GET', '/matches')->filter('.account-menu a[href="/matches/maps"]')->text());
    }

    public function testTakingBackNeedsTheToken(): void
    {
        $rule = $this->countAs('hix-2026', 'hix');
        $this->logInAs('referee1');

        $this->client->request('POST', sprintf('/matches/maps/%d/count-separately', $rule->id), server: ['HTTP_ORIGIN' => 'https://elsewhere.example']);

        self::assertGreaterThanOrEqual(400, $this->client->getResponse()->getStatusCode());
        self::assertNotNull($this->entityManager->find(MapAliasEntity::class, $rule->id));
    }

    /** Saving the match form for another reason must not make the rule final. */
    public function testTheMatchFormShowsTheMapAndKeepsTheReportedName(): void
    {
        $match = $this->play('hix-2026');
        foreach (static::getContainer()->get(TeamRepository::class)->findBy(['isDeactivated' => false], limit: 2) as $team) {
            $match->addResult($result = new MatchResultEntity());
            $result->team = $team;
        }
        $this->play('hix');
        $this->countAs('hix-2026', 'hix');
        $this->logInAs('referee1');

        $page = $this->client->request('GET', sprintf('/matches/%d/edit', $match->id));
        self::assertSame(['Not known', 'hix', 'Another map…'], $page->filter('#match_edit_map_known option')->each(static fn(Crawler $option): string => $option->text()));
        $this->client->submit($page->selectButton('Save changes')->form());

        self::assertResponseRedirects();
        $this->entityManager->clear();
        self::assertSame('hix-2026', $this->entityManager->find(MatchEntity::class, $match->id)?->map);
    }

    public function testANameHasOneRuleWhateverTheCase(): void
    {
        $this->countAs('hix-2026', 'hix');

        $this->expectException(UniqueConstraintViolationException::class);
        $this->countAs('HIX-2026', 'Pillbox');
    }

    /** @phpstan-impure another answer after each change */
    private function maps(): Crawler
    {
        $this->entityManager->clear();
        $this->logInAs('referee1');
        $page = $this->client->request('GET', '/matches/maps');
        self::assertResponseIsSuccessful();

        return $page;
    }

    /** @return list<array{string, string, string, list<string>}> name, state, matches, actions */
    private function rows(Crawler $page): array
    {
        return $page->filter('table tbody tr')->each(static fn(Crawler $row): array => [
            $row->filter('th bdi')->first()->text(),
            $row->filter('.league-pages__state')->text(''),
            $row->filter('td')->first()->text(),
            $row->filter('td [aria-label]')->each(static fn(Crawler $action): string => (string) $action->attr('aria-label')),
        ]);
    }

    private function play(string $map): MatchEntity
    {
        $match = new MatchEntity(static::getContainer()->get(UserRepository::class)->findOneBy(['username' => 'referee1']));
        $match->timestamp = new DateTimeImmutable('2026-09-26 19:30:00 UTC');
        $match->duration = new DateInterval('PT30M');
        $match->map = $map;
        $this->entityManager->persist($match);
        $this->entityManager->flush();

        return $match;
    }

    private function countAs(string $alias, string $name): MapAliasEntity
    {
        $this->entityManager->persist($rule = new MapAliasEntity($alias, $name));
        $this->entityManager->flush();

        return $rule;
    }

    private function logInAs(string $username): void
    {
        $this->client->loginUser(static::getContainer()->get(UserRepository::class)->findOneBy(['username' => $username]));
    }
}
