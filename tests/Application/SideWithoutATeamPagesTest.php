<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\MatchEntity;
use App\Entity\MatchResultEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Repository\TeamRepository;
use App\Repository\UserRepository;
use App\Service\MatchRatingService;
use DateInterval;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The team page, the player page, and "Your team" with a match against a side
 * without a league team (docs/design/daylight.md "Sides without a league
 * team"): "Red" with its dot, and no link anywhere to a team that is none.
 */
final class SideWithoutATeamPagesTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;
    private TeamEntity $team;
    private UserEntity $captain;
    private UserEntity $guest;
    private int $matchId;

    /** "Captain Team" beats "Red" 5:3 after every other match; captain1 and player2 are in the line-ups. */
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $container = static::getContainer();
        $this->entityManager = $container->get(EntityManagerInterface::class);
        $this->entityManager->beginTransaction();

        $this->team = $container->get(TeamRepository::class)->findOneBy(['name' => 'Captain Team']);
        $this->captain = $container->get(UserRepository::class)->findOneBy(['username' => 'captain1']);
        $this->guest = $container->get(UserRepository::class)->findOneBy(['username' => 'player2']);

        $match = new MatchEntity($container->get(UserRepository::class)->findOneBy(['username' => 'referee1']));
        $match->timestamp = new DateTimeImmutable('-31 minutes');
        $match->duration = new DateInterval('PT30M');
        foreach ([[$this->team, 'green', 5, $this->captain], [null, 'red', 3, $this->guest]] as [$team, $color, $score, $player]) {
            $side = new MatchResultEntity();
            $side->team = $team;
            $side->teamColor = $color;
            $side->score = $score;
            $side->addParticipant($player);
            $match->addResult($side);
        }
        $container->get(MatchRatingService::class)->applyRatings($match);
        $this->entityManager->persist($match);
        $this->entityManager->flush();
        $this->matchId = (int) $match->id;
        $this->entityManager->clear();
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
    }

    public function testTheTeamPageNamesTheColourAndSaysTheMatchIsNotCounted(): void
    {
        $page = $this->client->request('GET', sprintf('/teams/%d/show', $this->team->id));

        self::assertResponseIsSuccessful();
        $row = $this->row($page);
        self::assertStringStartsWith('Won 5:3 against Red', $this->text($row->filter('th')));
        self::assertSame('red', $row->filter('th .side-colour .team-dot')->attr('data-color'));
        self::assertSame('not rated', $this->text($row->filter('td.team-matches__change')));
        self::assertMatchesRegularExpression('~^Official matches between two league teams, the ones that move the rating\. Not counted: [^;.]+, against Red[;.]~', $this->text($page->filter('.stats__note')));
        self::assertStringContainsString('Won 5:3 against Red', $this->text($page->filter('.ledger tbody tr')->first()));
        self::assertStringNotContainsString('Red', $this->text($page->filter('.team-opponents')));
        $this->assertNoDeadTeamLink();
    }

    public function testThePlayerPageNamesTheColourThePlayerStoodFor(): void
    {
        $page = $this->client->request('GET', sprintf('/users/%d/show', $this->guest->id));

        self::assertResponseIsSuccessful();
        $row = $this->row($page);
        self::assertStringStartsWith('Lost 3:5 for Red against Captain Team', $this->text($row->filter('th')));
        self::assertSame('red', $row->filter('th .side-colour .team-dot')->attr('data-color'));
        self::assertSame(sprintf('/teams/%d/show', $this->team->id), $row->filter('th a')->attr('href'));
        self::assertStringNotContainsString('not rated', $this->text($row));
        $note = $this->text($page->filter('.stats__note'));
        self::assertStringStartsWith('Official matches with two sides, the ones that move the rating.', $note);
        self::assertStringNotContainsString('against Red', $note);
        $this->assertNoDeadTeamLink();
    }

    public function testYourTeamNamesTheColour(): void
    {
        $this->client->loginUser($this->captain);
        $page = $this->client->request('GET', '/home/your-team');

        self::assertResponseIsSuccessful();
        self::assertStringStartsWith('Won 5:3 against Red', $this->text($page->filter('.ledger tbody th')->first()));
        self::assertStringContainsString('against Red', $this->text($page->filter('.stats__note')));
        self::assertStringContainsString('Last match: won 5:3, not rated', $this->text($page->filter('.your-team__summary')));
        $this->assertNoDeadTeamLink();
    }

    private function row(Crawler $page): Crawler
    {
        return $page->filter('.team-matches tbody tr')->reduce(
            fn (Crawler $row): bool => $row->filter('td.team-matches__no')->text() === '#' . $this->matchId,
        );
    }

    private function assertNoDeadTeamLink(): void
    {
        self::assertDoesNotMatchRegularExpression('~/teams/0?/~', (string) $this->client->getResponse()->getContent());
    }

    private function text(Crawler $node): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $node->text()));
    }
}
