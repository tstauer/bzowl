<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Entity\MatchEntity;
use App\Entity\MatchResultEntity;
use App\Entity\TeamEntity;
use App\Enum\MatchTypeEnum;
use App\Repository\MatchRepository;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * DB-backed coverage for the replay window query: it feeds the rating replay,
 * so boundary inclusiveness, chronological order and tie-breaking all matter.
 * Each test runs in a transaction that is rolled back on teardown.
 */
class MatchRepositoryTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private MatchRepository $repository;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = self::getContainer()->get('doctrine')->getManager();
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

    private function createMatch(string $playedAt, MatchTypeEnum $type = MatchTypeEnum::OFFICIAL): MatchEntity
    {
        $team = new TeamEntity(null);
        $team->name = 'match-repo-test-' . bin2hex(random_bytes(6));
        $this->entityManager->persist($team);

        $match = new MatchEntity();
        $match->timestamp = new DateTimeImmutable($playedAt);
        $match->type = $type;

        $result = new MatchResultEntity();
        $result->team = $team;
        $match->addResult($result);

        $this->entityManager->persist($match);
        $this->entityManager->flush();

        return $match;
    }
}
