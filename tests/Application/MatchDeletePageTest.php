<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\MatchEntity;
use App\Entity\MatchResultEntity;
use App\Entity\UserEntity;
use App\Enum\MatchTypeEnum;
use App\Enum\PermissionEnum;
use App\Repository\TeamRepository;
use App\Repository\UserRepository;
use DateInterval;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The page that asks before a match is deleted (design/daylight "Matches: the
 * page that asks before deleting"): the match as on the match list and who
 * entered it, then only what deleting this one does, and the button.
 */
final class MatchDeletePageTest extends WebTestCase
{
    private const string GONE = 'The match disappears from the match list and from the pages of its teams and players.';
    private const string RATINGS = 'The ratings of its teams and players, and of all later matches, are recalculated as if it had never been played.';
    private const string PLAYER_RATINGS = 'The ratings of its players, and of all later matches, are recalculated as if it had never been played.';
    private const string SEASON = 'The standings of its season are counted again without it.';
    private const string FINAL = 'The match cannot be restored.';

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

    public function testTheMatchStandsBeforeTheQuestion(): void
    {
        [$id, $page] = $this->openDeletePage(MatchTypeEnum::OFFICIAL, 2);

        self::assertSame(sprintf('Delete match #%d?', $id), $page->filter('h1')->text());
        self::assertStringContainsString(sprintf('Delete match #%d?', $id), $page->filter('title')->text());
        $column = $page->filter('.confirm')->children();
        self::assertCount(2, $column, 'what it is about, then the box');
        self::assertSame('The match you are about to delete', $column->eq(0)->filter('table.match-table caption')->text());
        self::assertSame('Fri 1 Jan 2027, 12:00 UTC', $column->eq(0)->filter('.match-table__date-row time')->text());
        self::assertCount(2, $column->eq(0)->filter('.match-table__team'));
        self::assertSame('What happens', $column->eq(1)->filter('h2')->text());
        self::assertCount(0, $page->filter('.match-result, .match-players'), 'the whole match stays on its own page');
    }

    public function testTheButtonNamesTheMatch(): void
    {
        [$id, $page] = $this->openDeletePage(MatchTypeEnum::OFFICIAL, 2);

        $button = $page->filter('form[name="match_delete"] button.btn--danger');
        self::assertSame(sprintf('Delete match #%d', $id), $button->filter('.btn__label')->text());
        self::assertSame(sprintf('/matches/%d/show', $id), $page->filter('.form-actions a.btn--quiet')->attr('href'));
    }

    /** Two entries of one match have the same teams, score, and date; only this tells them apart. */
    public function testItSaysWhoEnteredTheMatchAsTheMatchPageDoes(): void
    {
        [$id, $page] = $this->openDeletePage(MatchTypeEnum::OFFICIAL, 2);

        $note = $page->filter('.confirm .match-note')->text();
        self::assertMatchesRegularExpression('~^Entered .+ by referee1$~', $note);
        self::assertSame($this->client->request('GET', sprintf('/matches/%d/show', $id))->filter('.match-note')->text(), $note);
    }

    /** @return iterable<string, array{MatchTypeEnum, int, list<string>}> */
    public static function effects(): iterable
    {
        yield 'a rated match' => [MatchTypeEnum::OFFICIAL, 2, [self::GONE, self::RATINGS, self::SEASON, self::FINAL]];
        yield 'three teams: not rated, but in the season' => [MatchTypeEnum::OFFICIAL, 3, [self::GONE, self::SEASON, self::FINAL]];
        yield 'a fun match' => [MatchTypeEnum::FUN, 2, [self::GONE, self::FINAL]];
        yield 'a single result' => [MatchTypeEnum::OFFICIAL, 1, [self::GONE, self::FINAL]];
        yield 'no result: on no list' => [MatchTypeEnum::OFFICIAL, 0, [self::FINAL]];
    }

    /** @param list<string> $expected */
    #[DataProvider('effects')]
    public function testItSaysOnlyWhatDeletingThisMatchDoes(MatchTypeEnum $type, int $teams, array $expected): void
    {
        [, $page] = $this->openDeletePage($type, $teams);

        $items = $page->filter('.confirm__list li');
        self::assertSame($expected, $items->each(static fn(Crawler $item): string => $item->text()));
        self::assertSame(self::FINAL, $items->last()->filter('strong')->text(), 'what cannot be undone stands out');
    }

    /** @return iterable<string, array{int, bool, list<string>}> teams beside "Red", with players, what happens */
    public static function effectsAgainstAColour(): iterable
    {
        yield 'with players on both sides' => [1, true, [self::GONE, self::PLAYER_RATINGS, self::FINAL]];
        yield 'without players' => [1, false, [self::GONE, self::FINAL]];
        yield 'three sides: in no standings' => [2, true, [self::GONE, self::FINAL]];
    }

    /** @param list<string> $expected */
    #[DataProvider('effectsAgainstAColour')]
    public function testAMatchAgainstAColourMovesOnlyTheRatingsOfItsPlayers(int $teams, bool $players, array $expected): void
    {
        [, $page] = $this->openDeletePage(MatchTypeEnum::OFFICIAL, $teams, colour: true, players: $players);

        self::assertSame($expected, $page->filter('.confirm__list li')->each(static fn(Crawler $item): string => $item->text()));
        self::assertStringContainsString('Red', $page->filter('.match-table .side-colour')->text());
    }

    public function testAMatchWithoutResultsSaysSoAndWhenItWasPlayed(): void
    {
        [, $page] = $this->openDeletePage(MatchTypeEnum::OFFICIAL, 0);

        self::assertCount(0, $page->filter('.match-table'));
        self::assertSame('Played on Fri 1 Jan 2027, 12:00 UTC. No results recorded for this match.', $page->filter('.confirm p')->first()->text());
        self::assertCount(1, $page->filter('.confirm .match-note'));
    }

    public function testEditingIsOfferedInstead(): void
    {
        [$id, $page] = $this->openDeletePage(MatchTypeEnum::OFFICIAL, 2);

        $why = $page->filter('.confirm__why');
        self::assertSame('Only a detail wrong? Edit the match instead.', $why->text());
        self::assertSame(sprintf('/matches/%d/edit', $id), $why->filter('a')->attr('href'));
        self::assertSame('Edit the match', $why->filter('a')->text());
    }

    /** Deleting and editing are two permissions: no link that ends in a refusal. */
    public function testEditingIsNotOfferedToThoseWhoMayOnlyDelete(): void
    {
        $viewer = $this->persona('player1')->setPermissions([PermissionEnum::MATCH_VIEW->value, PermissionEnum::MATCH_DELETE->value]);

        [, $page] = $this->openDeletePage(MatchTypeEnum::OFFICIAL, 2, $viewer);

        self::assertCount(0, $page->filter('.confirm__why'));
        self::assertCount(1, $page->filter('form[name="match_delete"]'));
    }

    /**
     * Opens the delete page of a new match, as admin1 unless told otherwise.
     *
     * @return array{int, Crawler}
     */
    private function openDeletePage(MatchTypeEnum $type, int $teams, ?UserEntity $viewer = null, bool $colour = false, bool $players = false): array
    {
        $match = new MatchEntity($this->persona('referee1'));
        $match->timestamp = new DateTimeImmutable('2027-01-01 12:00:00');
        $match->duration = new DateInterval('PT30M');
        $match->type = $type;
        $chosen = $teams === 0 ? [] : static::getContainer()->get(TeamRepository::class)->findBy([], ['id' => 'ASC'], $teams);
        self::assertCount($teams, $chosen);
        if ($colour) {
            $chosen[] = null;
        }
        foreach ($chosen as $score => $team) {
            $result = new MatchResultEntity();
            $result->team = $team;
            $result->teamColor = $team === null ? 'red' : null;
            $result->score = $score;
            if ($players) {
                $result->addParticipant($this->persona(['player1', 'player2', 'referee1'][$score]));
            }
            $match->addResult($result);
        }
        $this->entityManager->persist($match);
        $this->entityManager->flush();
        $id = (int) $match->id;

        $this->client->loginUser($viewer ?? $this->persona('admin1'));
        $page = $this->client->request('GET', sprintf('/matches/%d/delete', $id));
        self::assertResponseIsSuccessful();

        return [$id, $page];
    }

    private function persona(string $username): UserEntity
    {
        $user = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => $username]);
        self::assertNotNull($user, sprintf('The test database must contain the fixture persona "%s" (DefaultUsersStory).', $username));

        return $user;
    }
}
