<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Dto\MatchApi\ReportData;
use App\Dto\MatchApi\ReportTeamData;
use App\Entity\ServerEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Enum\MatchTypeEnum;
use App\Event\MatchReportedEvent;
use App\Event\MatchReportRejectedEvent;
use App\Exception\MatchApiException;
use App\Repository\MatchParticipationRepository;
use App\Repository\MatchReportRepository;
use App\Repository\MatchRepository;
use App\Repository\MatchResultRepository;
use App\Repository\TeamRepository;
use App\Repository\UserRepository;
use App\Service\EloCalculator;
use App\Service\EloParameters;
use App\Service\MatchApiRules;
use App\Service\MatchRatingService;
use App\Service\MatchReportService;
use DateTimeImmutable;
use Doctrine\DBAL\Driver\Exception as DriverException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\EventDispatcher\EventDispatcher;

/**
 * The cases of storing a report that need a database to misbehave. Everything
 * else is tested through the endpoint, in tests/Application/MatchApiReportTest.php.
 */
final class MatchReportServiceTest extends TestCase
{
    public function testReportThatLosesTheRaceIsToldToComeBack(): void
    {
        // Two requests with the same report arrive together. Both look, and both
        // see "not stored yet". The database lets one of them store the receipt;
        // the other one fails on the unique id of the report, and nothing of it
        // is stored. It must not get a "server error": the report is fine.
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('flush')->willThrowException($this->duplicateEntry());

        try {
            $this->service($entityManager, receiptExistsAfterwards: true)->record($this->report(), new ServerEntity(), '203.0.113.7');
            self::fail('The report should have been turned away.');
        } catch (MatchApiException $exception) {
            self::assertSame('report_in_progress', $exception->errorCode);
            self::assertSame(409, $exception->statusCode);
        }
    }

    public function testAnotherDuplicateInTheDatabaseIsNotDressedUpAsARepeat(): void
    {
        // The report is not stored, so "send it again" would be a lie that the
        // game server follows forever. Whatever else was there twice is a failure
        // of the website, and has to show up as one.
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('flush')->willThrowException($this->duplicateEntry());

        $this->expectException(UniqueConstraintViolationException::class);

        $this->service($entityManager, receiptExistsAfterwards: false)->record($this->report(), new ServerEntity(), null);
    }

    public function testOtherDatabaseFailuresAreNotDressedUpAsARepeat(): void
    {
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('flush')->willThrowException(new RuntimeException('The database is gone.'));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The database is gone.');

        $this->service($entityManager)->record($this->report(), new ServerEntity(), null);
    }

    public function testASideWithoutALeagueTeamIsStored(): void
    {
        $result = $this->service($this->createStub(EntityManagerInterface::class))
            ->record($this->report(redTeamId: null), new ServerEntity(), null);

        $red = $result->match->results->first();
        self::assertSame([null, 'red', 3], [$red->team, $red->teamColor, $red->score]);
        self::assertSame('Team 2', $result->match->results->last()->team?->name);
    }

    public function testFailedNotificationDoesNotCostTheMatch(): void
    {
        // The match is stored by then. An error now would make the game server
        // send it again, and learn nothing new.
        $result = $this->service(
            $this->createStub(EntityManagerInterface::class),
            dispatcher: $this->dispatcherWithABrokenListener(MatchReportedEvent::class),
        )->record($this->report(), new ServerEntity(), null);

        self::assertFalse($result->duplicate);
    }

    public function testFailedNotificationKeepsTheRefusalOfAnOldReport(): void
    {
        $service = $this->service(
            $this->createStub(EntityManagerInterface::class),
            dispatcher: $this->dispatcherWithABrokenListener(MatchReportRejectedEvent::class),
            now: '2026-09-20 20:00:00 UTC',
        );

        try {
            $service->record($this->report(), new ServerEntity(), null);
            self::fail('The report should have been refused.');
        } catch (MatchApiException $exception) {
            self::assertSame('validation_failed', $exception->errorCode);
        }
    }

    /**
     * @param class-string $event
     */
    private function dispatcherWithABrokenListener(string $event): EventDispatcher
    {
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener($event, static fn() => throw new RuntimeException('The messages are down.'));

        return $dispatcher;
    }

    private function duplicateEntry(): UniqueConstraintViolationException
    {
        return new UniqueConstraintViolationException(
            new class ('Duplicate entry') extends Exception implements DriverException {
                public function getSQLState(): string
                {
                    return '23000';
                }
            },
            null,
        );
    }

    private function service(
        EntityManagerInterface $entityManager,
        bool $receiptExistsAfterwards = false,
        ?EventDispatcher $dispatcher = null,
        string $now = '2026-09-01 20:00:00 UTC',
    ): MatchReportService {
        $reportRepository = $this->createStub(MatchReportRepository::class);
        $reportRepository->method('findOneBy')->willReturn(null);
        $reportRepository->method('isStored')->willReturn($receiptExistsAfterwards);

        $teamRepository = $this->createStub(TeamRepository::class);
        $teamRepository->method('findBy')->willReturn([$this->team(1), $this->team(2)]);

        $userRepository = $this->createStub(UserRepository::class);
        $userRepository->method('findBy')->willReturn([]);
        $userRepository->method('findOneBy')->willReturn(new UserEntity());

        $matchRepository = $this->createStub(MatchRepository::class);
        $matchRepository->method('findPlayedFrom')->willReturn([]);
        $resultRepository = $this->createStub(MatchResultRepository::class);
        $resultRepository->method('findLatestRatingForTeam')->willReturn(null);

        return new MatchReportService(
            $reportRepository,
            $teamRepository,
            $userRepository,
            new MatchRatingService(
                new EloCalculator(new EloParameters()),
                $matchRepository,
                $resultRepository,
                $this->createStub(MatchParticipationRepository::class),
            ),
            new MatchApiRules(),
            $entityManager,
            $dispatcher ?? new EventDispatcher(),
            new MockClock($now),
            new NullLogger(),
        );
    }

    private function report(?int $redTeamId = 1): ReportData
    {
        return new ReportData(
            '6f1c0c1e-2a4b-4c8d-9e0f-1a2b3c4d5e6f',
            MatchTypeEnum::OFFICIAL,
            new DateTimeImmutable('2026-09-01 18:00:03 UTC'),
            1800,
            [
                new ReportTeamData('red', $redTeamId, 3, []),
                new ReportTeamData('green', 2, 1, []),
            ],
        );
    }

    private function team(int $id): TeamEntity
    {
        $team = new TeamEntity();
        $team->id = $id;
        $team->name = 'Team ' . $id;

        return $team;
    }
}
