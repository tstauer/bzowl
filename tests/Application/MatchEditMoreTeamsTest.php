<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\MatchEntity;
use App\Entity\MatchResultEntity;
use App\Entity\TeamEntity;
use App\Enum\MatchTypeEnum;
use App\Repository\MatchRepository;
use App\Repository\MatchResultRepository;
use App\Repository\TeamRepository;
use App\Repository\UserRepository;
use App\Service\MatchRatingService;
use DateInterval;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * A match has two teams or more (design/daylight "Matches: more than two teams
 * in the form"). Game servers report matches of up to four teams, and whoever
 * may enter or edit matches adds and removes teams by hand. Official matches of
 * more than two teams are not rated but count in the season standings.
 */
final class MatchEditMoreTeamsTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        // One kernel across requests: everything is rolled back on teardown.
        $this->client->disableReboot();
        $this->entityManager = static::getContainer()->get('doctrine')->getManager();
        $this->entityManager->beginTransaction();
        $this->logInAs('referee1');
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
    }

    #[DataProvider('moreThanTwo')]
    public function testAScoreOfAMatchWithMoreTeamsCanBeCorrected(int $teams): void
    {
        $match = $this->persistMatch(array_slice([3, 2, 1, 0], 0, $teams));

        $crawler = $this->client->request('GET', sprintf('/matches/%d/edit', $match->id));
        self::assertCount($teams, $crawler->filter('.match-side'));
        $form = $crawler->selectButton('Save Changes')->form();
        $form['match_edit[results][2][score]'] = '7';
        $crawler = $this->client->submit($form);

        self::assertSame([], self::errors($crawler));
        self::assertResponseRedirects(sprintf('/matches/%d/show', $match->id));
        self::assertSame(array_slice([3, 2, 7, 0], 0, $teams), $this->storedScores($match));
    }

    /** @return iterable<string, array{int}> */
    public static function moreThanTwo(): iterable
    {
        yield 'three teams' => [3];
        yield 'four teams' => [4];
    }

    public function testANewMatchOfThreeTeamsIsSaved(): void
    {
        $teams = $this->teams(3);
        $values = $this->client->request('GET', '/matches/create')->selectButton('Save result')->form()->getPhpValues();
        foreach ([4, 2, 1] as $row => $score) {
            $values['match_edit']['results'][$row] = ['team' => (string) $teams[$row]->id, 'score' => (string) $score];
        }

        $this->client->request('POST', '/matches/create', $values);

        $match = static::getContainer()->get(MatchRepository::class)->findOneBy([], ['id' => 'DESC']);
        self::assertResponseRedirects(sprintf('/matches/%d/show', $match->id));
        self::assertSame([4, 2, 1], $this->storedScores($match));
        self::assertSame([null, null, null], $this->storedRatings($match));
    }

    /**
     * Added by hand, a third team ends the rating of a rated match: its old
     * ratings go, so no later match starts a team from them.
     */
    public function testAThirdTeamAddedToARatedMatchClearsItsRatings(): void
    {
        $match = $this->persistMatch([3, 1], rated: true);
        self::assertNotContains(null, $this->storedRatings($match), 'the two-team match starts rated');
        $third = $this->teams(3)[2];
        $values = $this->editValues($match);
        $values['match_edit']['results'][2] = ['team' => (string) $third->id, 'score' => '0'];

        $this->client->request('POST', sprintf('/matches/%d/edit', $match->id), $values);

        self::assertResponseRedirects(sprintf('/matches/%d/show', $match->id));
        self::assertSame([3, 1, 0], $this->storedScores($match));
        self::assertSame([null, null, null], $this->storedRatings($match));
    }

    /** Removing the first of three teams leaves two, and they are rated. */
    public function testRemovingTheFirstOfThreeTeamsRatesTheTwoLeft(): void
    {
        $match = $this->persistMatch([0, 3, 1]);
        $values = $this->editValues($match);
        unset($values['match_edit']['results'][0]);

        $this->client->request('POST', sprintf('/matches/%d/edit', $match->id), $values);

        self::assertResponseRedirects(sprintf('/matches/%d/show', $match->id));
        self::assertSame([3, 1], $this->storedScores($match));
        self::assertNotContains(null, $this->storedRatings($match));
    }

    /** Removing a team is a change like any other: the match says who made it. */
    public function testRemovingATeamMarksWhoEditedTheMatch(): void
    {
        $match = $this->persistMatch([0, 3, 1]);
        $this->logInAs('admin1');
        $values = $this->editValues($match);
        unset($values['match_edit']['results'][2]);

        $this->client->request('POST', sprintf('/matches/%d/edit', $match->id), $values);

        self::assertResponseRedirects(sprintf('/matches/%d/show', $match->id));
        $editor = $this->entityManager->getConnection()->fetchOne(
            'SELECT u.username FROM bzowl_match m JOIN bzowl_user u ON u.id = m.last_modified_by WHERE m.id = ?',
            [$match->id],
        );
        self::assertSame('admin1', $editor);
    }

    /**
     * Ties are part of the game: a shared second place, or everyone level.
     *
     * @param list<int> $scores
     */
    #[DataProvider('ties')]
    public function testTiesAmongMoreTeamsAreSaved(array $scores): void
    {
        $match = $this->persistMatch([1, 1, 1]);
        $values = $this->editValues($match);
        foreach ($scores as $row => $score) {
            $values['match_edit']['results'][$row]['score'] = (string) $score;
        }

        $this->client->request('POST', sprintf('/matches/%d/edit', $match->id), $values);

        self::assertResponseRedirects(sprintf('/matches/%d/show', $match->id));
        self::assertSame($scores, $this->storedScores($match));
    }

    /** @return iterable<string, array{list<int>}> */
    public static function ties(): iterable
    {
        yield 'shared second place' => [[4, 2, 2]];
        yield 'everyone level' => [[3, 3, 3]];
    }

    public function testATeamTwiceAmongFourIsRefusedAtTheRepeat(): void
    {
        $match = $this->persistMatch([3, 2, 1, 0]);
        $values = $this->editValues($match);
        $values['match_edit']['results'][3]['team'] = $values['match_edit']['results'][1]['team'];

        $crawler = $this->client->request('POST', sprintf('/matches/%d/edit', $match->id), $values);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['Choose a team other than team 2.'], self::errors($crawler->filter('.match-side')->eq(3)));
        self::assertSame([3, 2, 1, 0], $this->storedScores($match));
    }

    public function testOneTeamIsRefused(): void
    {
        $match = $this->persistMatch([3, 1]);
        $values = $this->editValues($match);
        unset($values['match_edit']['results'][1]);

        $crawler = $this->client->request('POST', sprintf('/matches/%d/edit', $match->id), $values);

        self::assertResponseStatusCodeSame(422);
        self::assertContains('A match must have at least 2 teams.', self::errors($crawler->filter('.match-sides')));
    }

    public function testAFunMatchOfThreeTeamsIsSavedWithoutRatings(): void
    {
        $match = $this->persistMatch([3, 2, 1]);
        $values = $this->editValues($match);
        $values['match_edit']['type'] = MatchTypeEnum::FUN->value;

        $this->client->request('POST', sprintf('/matches/%d/edit', $match->id), $values);

        self::assertResponseRedirects(sprintf('/matches/%d/show', $match->id));
        self::assertSame('fun', $this->entityManager->getConnection()->fetchOne('SELECT type FROM bzowl_match WHERE id = ?', [$match->id]));
        self::assertSame([null, null, null], $this->storedRatings($match));
    }

    /**
     * An official match of three teams counts in the standings of the season it
     * was played in: a fun match does not, and a match moved to another time
     * counts there.
     */
    public function testTypeAndTimeDecideWhereAMatchOfThreeTeamsCounts(): void
    {
        $match = $this->persistMatch([3, 2, 1]);
        $results = static::getContainer()->get(MatchResultRepository::class);
        $january = [new DateTimeImmutable('2027-01-01'), new DateTimeImmutable('2027-02-01')];
        $march = [new DateTimeImmutable('2027-03-01'), new DateTimeImmutable('2027-04-01')];
        self::assertArrayHasKey($match->id, $results->findOfficialScoresBetween(...$january));

        $values = $this->editValues($match);
        $values['match_edit']['type'] = MatchTypeEnum::FUN->value;
        $this->client->request('POST', sprintf('/matches/%d/edit', $match->id), $values);
        self::assertArrayNotHasKey($match->id, $results->findOfficialScoresBetween(...$january));

        $values = $this->editValues($match);
        $values['match_edit']['type'] = MatchTypeEnum::OFFICIAL->value;
        $values['match_edit']['timestamp'] = '2027-03-10T12:00';
        $this->client->request('POST', sprintf('/matches/%d/edit', $match->id), $values);

        self::assertResponseRedirects(sprintf('/matches/%d/show', $match->id));
        self::assertArrayNotHasKey($match->id, $results->findOfficialScoresBetween(...$january));
        self::assertSame(3, count($results->findOfficialScoresBetween(...$march)[$match->id] ?? []));
        self::assertSame([null, null, null], $this->storedRatings($match));
    }

    /** @return array<string, mixed> the edit form's values as the page sends them */
    private function editValues(MatchEntity $match): array
    {
        $crawler = $this->client->request('GET', sprintf('/matches/%d/edit', $match->id));
        self::assertResponseIsSuccessful();

        return $crawler->selectButton('Save Changes')->form()->getPhpValues();
    }

    /**
     * @param list<int> $scores one team per score, in this order
     * @param bool $rated whether the ratings are applied as entering would
     */
    private function persistMatch(array $scores, bool $rated = false): MatchEntity
    {
        $referee = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => 'referee1']);
        self::assertNotNull($referee);
        $teams = $this->teams(count($scores));

        $match = new MatchEntity($referee);
        $match->timestamp = new DateTimeImmutable('2027-01-01 12:00:00');
        $match->duration = new DateInterval('PT30M');
        foreach ($scores as $index => $score) {
            $result = new MatchResultEntity();
            $result->team = $teams[$index];
            $result->score = $score;
            $match->addResult($result);
        }
        if ($rated) {
            static::getContainer()->get(MatchRatingService::class)->applyRatings($match);
        }
        $this->entityManager->persist($match);
        $this->entityManager->flush();

        return $match;
    }

    /** @return list<TeamEntity> */
    private function teams(int $count): array
    {
        $teams = static::getContainer()->get(TeamRepository::class)->findBy([], ['id' => 'ASC'], $count);
        self::assertCount($count, $teams, 'the fixtures provide enough teams');

        return $teams;
    }

    /** @return list<int> */
    private function storedScores(MatchEntity $match): array
    {
        return array_map(intval(...), $this->entityManager->getConnection()->fetchFirstColumn(
            'SELECT score FROM bzowl_match_result WHERE match_id = ? ORDER BY id',
            [$match->id],
        ));
    }

    /** @return list<?int> the rating after the match, per team */
    private function storedRatings(MatchEntity $match): array
    {
        return array_map(
            static fn(mixed $rating): ?int => $rating === null ? null : (int) $rating,
            $this->entityManager->getConnection()->fetchFirstColumn(
                'SELECT new_rating FROM bzowl_match_result WHERE match_id = ? ORDER BY id',
                [$match->id],
            ),
        );
    }

    /** @return list<string> */
    private static function errors(Crawler $crawler): array
    {
        return $crawler->filter('.form-error')->each(static fn(Crawler $error): string => trim($error->text()));
    }

    private function logInAs(string $username): void
    {
        $this->client->request('GET', '/login/test/' . $username);
        self::assertResponseRedirects('/');
    }
}
