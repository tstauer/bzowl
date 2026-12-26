<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\MatchEntity;
use App\Entity\MatchResultEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Repository\TeamRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * A team's rating shows its rank image next to the number
 * (templates/components/rating.html.twig): one image per 100 points. A team
 * without an official match shows the starting rating and its image.
 */
final class TeamRatingPageTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        // One kernel across requests, so the rolled-back transaction below
        // keeps these teams away from the fixture data other tests read.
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

    public function testRatedTeamShowsItsRankImageOnTheTeamPage(): void
    {
        $team = $this->persistTeam();
        $this->persistOfficialResult($team, 1387);
        $this->logInAs('player1');

        $rating = $this->ratingOn(sprintf('/teams/%d/show', $team->id), 'dd');

        // 1387 falls in the 1300 step (1300 to 1399).
        self::assertCount(1, $rating->filter('.rank[data-rank="1300"]'));
        self::assertSame('1387', $rating->filter('.rating__num')->text());
    }

    /**
     * The rank image is its file's SVG in the page, hidden from screen
     * readers, without the title: the number beside it says the rating, and
     * the title would add English text to it (design/daylight/README.md "Rank
     * image written into the page").
     */
    public function testTheRankImageIsWrittenIntoThePageWithoutItsTitle(): void
    {
        $team = $this->persistTeam();
        $this->persistOfficialResult($team, 1387);
        $this->logInAs('player1');

        $rating = $this->ratingOn(sprintf('/teams/%d/show', $team->id), 'dd');

        $rank = $rating->filter('.rank[data-rank="1300"]');
        self::assertSame('true', $rank->attr('aria-hidden'));
        self::assertCount(1, $rank->filter('svg > path'));
        self::assertCount(0, $rank->filter('title'));
        self::assertSame('1387', trim($rating->text()));
    }

    public function testTeamWithoutOfficialMatchShowsTheStartingRatingAndItsImage(): void
    {
        $team = $this->persistTeam();
        $this->logInAs('player1');

        $rating = $this->ratingOn(sprintf('/teams/%d/show', $team->id), 'dd');

        self::assertCount(1, $rating->filter('.rank[data-rank="1200"]'));
        self::assertSame('1200', $rating->filter('.rating__num')->text());
    }

    public function testRatingsBeyondTheLastStepShareTheOutermostImages(): void
    {
        $strong = $this->persistTeam();
        $this->persistOfficialResult($strong, 2034);
        $weak = $this->persistTeam();
        $this->persistOfficialResult($weak, 655);
        $this->logInAs('player1');

        self::assertCount(1, $this->ratingOn(sprintf('/teams/%d/show', $strong->id), 'dd')->filter('.rank[data-rank="1900"]'));
        self::assertCount(1, $this->ratingOn(sprintf('/teams/%d/show', $weak->id), 'dd')->filter('.rank[data-rank="700"]'));
    }

    public function testTeamListShowsTheRankImage(): void
    {
        $team = $this->persistTeam();
        $this->persistOfficialResult($team, 1387);
        $this->logInAs('player1');

        $crawler = $this->client->request('GET', '/teams');

        self::assertResponseIsSuccessful();
        $row = $crawler->filter('tbody tr')->reduce(
            static fn(Crawler $tr): bool => str_contains($tr->text(), $team->name),
        );
        self::assertCount(1, $row);
        self::assertCount(1, $row->filter('.rating .rank[data-rank="1300"]'));
    }

    private function ratingOn(string $url, string $container): Crawler
    {
        $crawler = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();

        $rating = $crawler->filter($container . ' .rating');
        self::assertCount(1, $rating);

        return $rating;
    }

    private function persistTeam(): TeamEntity
    {
        $captain = new UserEntity();
        $captain->username = 'rating-test-' . bin2hex(random_bytes(4));
        $this->entityManager->persist($captain);

        $team = new TeamEntity($captain);
        $team->name = 'rating-test-' . bin2hex(random_bytes(6));
        $this->entityManager->persist($team);
        $this->entityManager->flush();

        return $team;
    }

    /**
     * A team is ranked from its founding, at the start rating (docs/domain/teams.md
     * "Active and inactive"); the Rating card says so in one sentence, without
     * an empty line or list (design/daylight README "Team: a new team before
     * its first match").
     */
    public function testANewTeamIsRankedAndStandsAtTheStartRating(): void
    {
        $team = $this->persistTeam();
        $this->logInAs('player1');

        $crawler = $this->client->request('GET', sprintf('/teams/%d/show', $team->id));

        self::assertMatchesRegularExpression('/1200\s+· rank \d+ of \d+/', $crawler->filter('.team-head__meta')->text());
        $this->assertRatingIsOneSentence($crawler, $team->name);
    }

    /** Fun matches move no rating: "Recent matches" lists them, the Rating card has nothing to add. */
    public function testATeamWithFunMatchesOnlyHasNoRatingList(): void
    {
        // DemoDataStory: Fun Team A has played fun matches only.
        $team = static::getContainer()->get(TeamRepository::class)->findOneBy(['name' => 'Fun Team A']);
        self::assertInstanceOf(TeamEntity::class, $team);
        $this->logInAs('player1');

        $crawler = $this->client->request('GET', sprintf('/teams/%d/show', $team->id));

        self::assertGreaterThan(0, $crawler->filter('#team-matches tbody tr')->count());
        $this->assertRatingIsOneSentence($crawler, 'Fun Team A');
    }

    private function assertRatingIsOneSentence(Crawler $crawler, string $name): void
    {
        $card = $crawler->filter('section[aria-labelledby="team-rating-title"]');
        self::assertSame(
            sprintf('%s stands at the start rating of 1200 until its first official two-team match.', $name),
            trim($card->filter('.card__body')->text()),
        );
        self::assertCount(0, $card->filter('figure, details'));
    }

    /** design/daylight README "Team: recent matches before the first match". */
    public function testBeforeTheFirstMatchTheListSaysWhenOneShowsUp(): void
    {
        $team = $this->persistTeam();
        $this->logInAs('player1');

        $crawler = $this->client->request('GET', sprintf('/teams/%d/show', $team->id));

        self::assertSame('Recent matches', trim($crawler->filter('#team-matches-title')->text()), 'no count without a match');
        self::assertSame(
            'No matches yet. A match shows up here as soon as its result is recorded.',
            trim($crawler->filter('#team-matches .team-empty')->text()),
        );
    }

    /**
     * An official match result with a stored rating, as the rating replay
     * leaves it: the team's latest rating is then this value.
     */
    private function persistOfficialResult(TeamEntity $team, int $newRating): void
    {
        $referee = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => 'referee1']);
        self::assertNotNull($referee, 'The test database must contain the fixture persona "referee1" (DefaultUsersStory).');

        $match = new MatchEntity($referee);
        $result = new MatchResultEntity();
        $result->team = $team;
        $result->oldRating = 1200;
        $result->newRating = $newRating;
        $match->addResult($result);

        $this->entityManager->persist($match);
        $this->entityManager->flush();
    }

    private function logInAs(string $username): void
    {
        $this->client->request('GET', '/login/test/' . $username);
        self::assertResponseRedirects('/');
        $this->client->followRedirect();
    }
}
