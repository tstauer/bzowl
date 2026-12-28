<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Dto\ListPageViewData;
use App\Entity\MatchEntity;
use App\Entity\MatchResultEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Enum\MatchTypeEnum;
use App\Repository\MatchRepository;
use App\Service\ListPaginator;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * DB-backed coverage for the replay window query: it feeds the rating replay,
 * so boundary inclusiveness, chronological order, and tie-breaking all matter.
 * Each test runs in a transaction that is rolled back on teardown.
 */
class MatchRepositoryTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private MatchRepository $repository;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        // MatchEntity declares no repositoryClass, so the repository comes from the container.
        $this->repository = self::getContainer()->get(MatchRepository::class);
        $this->entityManager->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
    }

    public function testFindPlayedFromReturnsMatchesChronologicallyFromTheBoundary(): void
    {
        $before = $this->createMatch('2026-03-01 11:00:00');
        $at = $this->createMatch('2026-03-01 12:00:00');
        $after = $this->createMatch('2026-03-02 12:00:00');

        $windowIds = $this->windowIds(
            new DateTimeImmutable('2026-03-01 12:00:00'),
            [$before->id, $at->id, $after->id],
        );

        // The boundary is inclusive (a match at exactly T can be affected by an
        // edit at T), and fixtures may contribute further matches around ours.
        $this->assertSame([$at->id, $after->id], $windowIds);
    }

    public function testFindPlayedFromIncludesFunMatchesAndBreaksTiesById(): void
    {
        $official = $this->createMatch('2026-03-01 12:00:00');
        $fun = $this->createMatch('2026-03-01 12:00:00', MatchTypeEnum::FUN);

        $windowIds = $this->windowIds(
            new DateTimeImmutable('2026-03-01 12:00:00'),
            [$official->id, $fun->id],
        );

        // Same kickoff time: the recording order (id) decides, and unrated
        // matches stay in the window so the replay can clear stale ratings.
        $this->assertSame([$official->id, $fun->id], $windowIds);
    }

    /**
     * The replay reads both results of a match: with one of them missing, it
     * would take the match for unrated and clear its ratings.
     */
    public function testFindPlayedFromKeepsASideWithoutATeam(): void
    {
        $match = $this->createMatchOf('2026-03-01 12:00:00', [$this->createTeam(), null]);
        $colours = $this->createMatchOf('2026-03-01 13:00:00', [null, null]);
        $this->entityManager->clear();

        $found = [];
        foreach ($this->repository->findPlayedFrom(new DateTimeImmutable('2026-03-01 12:00:00')) as $played) {
            $found[$played->id] = $played->results->count();
        }

        $this->assertSame(2, $found[$match->id] ?? null);
        $this->assertSame(2, $found[$colours->id] ?? null);
    }

    /** The replay rates every player of every match; a query per side would cost thousands after an import. */
    public function testTheReplayReadsThePlayersOfAllMatchesAtOnce(): void
    {
        $match = $this->createMatch('2999-01-01 12:00:00', resultCount: 2);
        $player = $this->entityManager->getRepository(UserEntity::class)->findOneBy(['username' => 'player1']);
        foreach ($match->results as $result) {
            $result->addParticipant($player);
        }
        $this->createMatch('2999-01-02 12:00:00', resultCount: 2);
        $this->entityManager->flush();
        $this->entityManager->clear();
        $queries = self::getContainer()->get('doctrine.debug_data_holder');
        $queries->reset();

        $players = [];
        foreach ($this->repository->findPlayedFrom(new DateTimeImmutable('2999-01-01 00:00:00')) as $played) {
            foreach ($played->results as $result) {
                $players[] = $result->participations->count();
            }
        }

        $this->assertSame([1, 1, 0, 0], $players);
        $this->assertCount(1, $queries->getData()['default']);
    }

    public function testListQueryKeepsASideWithoutATeam(): void
    {
        $match = $this->createMatchOf('2999-01-01 12:00:00', [$this->createTeam(), null]);
        $colours = $this->createMatchOf('2999-01-02 12:00:00', [null, null]);
        $this->entityManager->clear();

        $listed = [];
        foreach ($this->listPage(1, 10)->items as $item) {
            $listed[$item->id] = $item->results->count();
        }

        $this->assertSame([$colours->id => 2, $match->id => 2], $listed);
    }

    /** Two sides called "Red" are not the same opponent. */
    public function testFindOtherMatchesBetweenLooksOnlyAtLeagueTeams(): void
    {
        [$a, $b] = [$this->createTeam(), $this->createTeam()];
        $this->createMatchOf('2026-03-01 20:00:00', [$a, null]);
        $withAColour = $this->createMatchOf('2026-03-02 20:00:00', [$a, $b, null]);
        $againstAColour = $this->createMatchOf('2026-03-03 20:00:00', [$a, null]);
        $between = $this->createMatchOf('2026-03-04 20:00:00', [$a, $b]);

        $this->assertSame([], $this->repository->findOtherMatchesBetween($againstAColour, 10));
        $this->assertSame([$withAColour], $this->repository->findOtherMatchesBetween($between, 10));
        $this->assertSame([$between], $this->repository->findOtherMatchesBetween($withAColour, 10));
    }

    public function testListQueryPagesWholeMatchesNewestFirst(): void
    {
        $older = $this->createMatch('2999-01-01 12:00:00', resultCount: 2);
        $newer = $this->createMatch('2999-01-02 12:00:00', resultCount: 2);
        $sameTimeLater = $this->createMatch('2999-01-02 12:00:00', resultCount: 2);
        $this->entityManager->clear();

        $page = $this->listPage(1, 2);

        // A LIMIT on the joined rows would return a single match here. Equal
        // kickoff times fall back to the recording order (newest id first).
        $this->assertSame([$sameTimeLater->id, $newer->id], array_map(static fn(MatchEntity $m): int => $m->id, $page->items));
        foreach ($page->items as $match) {
            $this->assertCount(2, $match->results);
        }

        $this->assertSame([$older->id], array_map(static fn(MatchEntity $m): int => $m->id, $this->listPage(2, 2)->items));
    }

    public function testListQueryCountsMatchesNotResultRows(): void
    {
        $this->createMatch('2999-01-01 12:00:00', resultCount: 2);
        $this->createMatch('2999-01-02 12:00:00', resultCount: 3);

        $this->assertSame(2, $this->listPage(1, 50)->pagination->total);
    }

    public function testListQueryLoadsWhoEnteredEachMatchUpFront(): void
    {
        // The list builds the footnote data for every row; a lazy user per row
        // would cost one extra query per match.
        $match = $this->createMatch('2026-03-01 12:00:00');
        $this->entityManager->clear();

        $loaded = $this->repository->createListQueryBuilder()
            ->andWhere('m.id = :id')
            ->setParameter('id', $match->id)
            ->getQuery()
            ->getSingleResult();

        $this->assertFalse($this->entityManager->isUninitializedObject($loaded->createdBy));
    }

    public function testKickoffIsStoredAsUtcInstant(): void
    {
        $match = $this->createMatch('2999-10-27T02:30:00+02:00');
        $this->entityManager->clear();

        $reloaded = $this->repository->find($match->id)->timestamp;

        // Same instant, handed back in UTC — whatever offset it was entered with.
        $this->assertEquals(new DateTimeImmutable('2999-10-27T00:30:00Z'), $reloaded);
        $this->assertSame('+00:00', $reloaded->format('P'));
    }

    public function testRepeatedDaylightSavingHourKeepsChronologicalOrder(): void
    {
        // When DST ends, 02:30 happens twice (+02:00, then +01:00). The later
        // match is recorded first, so only the real instants give this order.
        $second = $this->createMatch('2999-10-27T02:30:00+01:00', resultCount: 2);
        $first = $this->createMatch('2999-10-27T02:30:00+02:00', resultCount: 2);
        $this->entityManager->clear();

        $listed = array_map(static fn(MatchEntity $m): int => $m->id, $this->listPage(1, 50)->items);
        $this->assertSame([$second->id, $first->id], $listed);

        $this->assertSame(
            [$first->id, $second->id],
            $this->windowIds(new DateTimeImmutable('2999-10-27T00:00:00Z'), [$first->id, $second->id]),
        );
    }

    public function testFindPlayedFromComparesInstantsNotWallClockTimes(): void
    {
        $before = $this->createMatch('2026-03-01T11:00:00Z');
        $at = $this->createMatch('2026-03-01T12:00:00Z');

        // 13:00 at +01:00 is 12:00 UTC: the boundary includes $at but not $before.
        $windowIds = $this->windowIds(
            new DateTimeImmutable('2026-03-01T13:00:00+01:00'),
            [$before->id, $at->id],
        );

        $this->assertSame([$at->id], $windowIds);
    }

    public function testCountByTypeBetweenCountsEachMatchOnce(): void
    {
        $this->createMatch('2999-04-01T00:00:00Z');
        $this->createMatch('2999-05-01T12:00:00Z', MatchTypeEnum::FUN, resultCount: 2);
        $this->createMatch('2999-07-01T00:00:00Z');

        $counts = $this->repository->countByTypeBetween(
            new DateTimeImmutable('2999-04-01T00:00:00Z'),
            new DateTimeImmutable('2999-07-01T00:00:00Z'),
        );

        $this->assertSame(['official' => 1, 'fun' => 1], $counts);
    }

    public function testCountByTypeBetweenListsEveryTypeEvenWithoutMatches(): void
    {
        $counts = $this->repository->countByTypeBetween(
            new DateTimeImmutable('2998-04-01T00:00:00Z'),
            new DateTimeImmutable('2998-07-01T00:00:00Z'),
        );

        $this->assertSame(['official' => 0, 'fun' => 0], $counts);
    }

    public function testFindMapsBetweenListsTheMapOfEachMatch(): void
    {
        foreach (['2999-03-31T23:59:59Z' => 'before', '2999-04-01T00:00:00Z' => 'hix', '2999-05-01T12:00:00Z' => 'HiX', '2999-06-30T23:59:59Z' => 'hix', '2999-07-01T00:00:00Z' => 'after'] as $playedAt => $map) {
            $this->createMatch($playedAt, $map === 'HiX' ? MatchTypeEnum::FUN : MatchTypeEnum::OFFICIAL, resultCount: 2)->map = $map;
        }
        $this->createMatch('2999-05-02T12:00:00Z');
        $this->entityManager->flush();

        $maps = $this->repository->findMapsBetween(
            new DateTimeImmutable('2999-04-01T00:00:00Z'),
            new DateTimeImmutable('2999-07-01T00:00:00Z'),
        );

        $this->assertEqualsCanonicalizing([
            ['map' => 'hix', 'type' => MatchTypeEnum::OFFICIAL],
            ['map' => 'HiX', 'type' => MatchTypeEnum::FUN],
            ['map' => 'hix', 'type' => MatchTypeEnum::OFFICIAL],
        ], $maps);
    }

    /**
     * A page of the match list, restricted to the probes (played in 2999) so
     * the fixture history does not interfere.
     *
     * @return ListPageViewData<MatchEntity>
     */
    /**
     * Below a match: the other matches in which at least two of its teams
     * played, newest first (design/daylight README "Match page: result,
     * players, entry", "Below the match"; page match-3).
     */
    public function testFindOtherMatchesBetweenListsMatchesWithTwoOfTheTeamsNewestFirst(): void
    {
        [$a, $b, $c, $d] = [$this->createTeam(), $this->createTeam(), $this->createTeam(), $this->createTeam()];
        $match = $this->createMatchOf('2026-03-10 20:00:00', [$a, $b]);
        $older = $this->createMatchOf('2026-03-01 20:00:00', [$b, $a]);
        $withAThird = $this->createMatchOf('2026-03-05 20:00:00', [$a, $c, $b]);
        $later = $this->createMatchOf('2026-03-20 20:00:00', [$a, $b]);
        $this->createMatchOf('2026-03-06 20:00:00', [$a, $c]);
        $this->createMatchOf('2026-03-07 20:00:00', [$b, $d]);

        $ids = array_map(static fn (MatchEntity $m): ?int => $m->id, $this->repository->findOtherMatchesBetween($match, 10));

        $this->assertSame([$later->id, $withAThird->id, $older->id], $ids);
    }

    public function testFindOtherMatchesBetweenThreeTeamsTakesAnyTwoOfThem(): void
    {
        [$a, $b, $c, $d] = [$this->createTeam(), $this->createTeam(), $this->createTeam(), $this->createTeam()];
        $match = $this->createMatchOf('2026-03-10 20:00:00', [$a, $b, $c]);
        $ac = $this->createMatchOf('2026-03-06 20:00:00', [$a, $c]);
        $bc = $this->createMatchOf('2026-03-07 20:00:00', [$d, $b, $c]);
        $this->createMatchOf('2026-03-08 20:00:00', [$a, $d]);

        $ids = array_map(static fn (MatchEntity $m): ?int => $m->id, $this->repository->findOtherMatchesBetween($match, 10));

        $this->assertSame([$bc->id, $ac->id], $ids);
    }

    public function testFindOtherMatchesBetweenStopsAtTheLimitAndLoadsTheResults(): void
    {
        [$a, $b] = [$this->createTeam(), $this->createTeam()];
        $match = $this->createMatchOf('2026-03-10 20:00:00', [$a, $b]);
        $this->createMatchOf('2026-03-01 20:00:00', [$a, $b]);
        $newest = $this->createMatchOf('2026-03-03 20:00:00', [$a, $b]);
        $this->createMatchOf('2026-03-02 20:00:00', [$a, $b]);
        $this->entityManager->clear();

        $found = $this->repository->findOtherMatchesBetween($this->repository->find($match->id), 2);

        $this->assertCount(2, $found);
        $this->assertSame($newest->id, $found[0]->id);
        $this->assertCount(2, $found[0]->results, 'every result of a listed match, not only the matching ones');
    }

    private function createTeam(): TeamEntity
    {
        $team = new TeamEntity(null);
        $team->name = 'match-repo-test-' . bin2hex(random_bytes(6));
        $this->entityManager->persist($team);

        return $team;
    }

    /** @param list<TeamEntity|null> $teams null: a side without a league team, only "red" */
    private function createMatchOf(string $playedAt, array $teams): MatchEntity
    {
        $match = new MatchEntity($this->entityManager->getRepository(UserEntity::class)->findOneBy(['username' => 'referee1']));
        $match->timestamp = new DateTimeImmutable($playedAt);
        foreach ($teams as $team) {
            $result = new MatchResultEntity();
            $result->team = $team;
            $result->teamColor = $team === null ? 'red' : null;
            $match->addResult($result);
        }
        $this->entityManager->persist($match);
        $this->entityManager->flush();

        return $match;
    }

    private function listPage(int $page, int $perPage): ListPageViewData
    {
        $queryBuilder = $this->repository->createListQueryBuilder()
            ->andWhere('m.timestamp >= :probesFrom')
            ->setParameter('probesFrom', new DateTimeImmutable('2999-01-01 00:00:00'));

        $listPage = (new ListPaginator())->paginate($queryBuilder, $page, $perPage, fetchJoinCollection: true);
        $this->assertNotNull($listPage);

        return $listPage;
    }

    /**
     * @param list<int> $probeIds
     * @return list<int> our probe ids in the order the window returns them
     */
    private function windowIds(DateTimeImmutable $from, array $probeIds): array
    {
        $windowIds = array_map(
            static fn(MatchEntity $match): int => $match->id,
            $this->repository->findPlayedFrom($from),
        );

        return array_values(array_intersect($windowIds, $probeIds));
    }

    private function createMatch(
        string $playedAt,
        MatchTypeEnum $type = MatchTypeEnum::OFFICIAL,
        int $resultCount = 1,
    ): MatchEntity {
        $match = new MatchEntity($this->entityManager->getRepository(UserEntity::class)->findOneBy(['username' => 'referee1']));
        $match->timestamp = new DateTimeImmutable($playedAt);
        $match->type = $type;

        for ($i = 0; $i < $resultCount; $i++) {
            $team = new TeamEntity(null);
            $team->name = 'match-repo-test-' . bin2hex(random_bytes(6));
            $this->entityManager->persist($team);

            $result = new MatchResultEntity();
            $result->team = $team;
            $match->addResult($result);
        }

        $this->entityManager->persist($match);
        $this->entityManager->flush();

        return $match;
    }
}
