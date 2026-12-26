<?php

declare(strict_types=1);

namespace App\Tests\Subscriber;

use App\Dto\MatchApi\ReportData;
use App\Dto\MatchApi\ReportTeamData;
use App\Entity\MatchEntity;
use App\Entity\MatchReportEntity;
use App\Entity\MatchResultEntity;
use App\Entity\MessageEntity;
use App\Entity\ServerEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Enum\MatchTypeEnum;
use App\Event\MatchReportedEvent;
use App\Event\MatchReportRejectedEvent;
use App\Repository\MessageRecipientRepository;
use App\Repository\TeamRepository;
use App\Service\MatchApiRules;
use App\Service\MessageService;
use App\Service\SiteUrlGenerator;
use App\Subscriber\MatchReportNotificationSubscriber;
use DateInterval;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

final class MatchReportNotificationSubscriberTest extends TestCase
{
    private const string MATCH_URL = 'https://league.example/matches/4711/show';

    private ?MessageEntity $sent = null;
    private UserEntity $apiUser;
    private TeamEntity $maverics;
    private TeamEntity $owls;

    protected function setUp(): void
    {
        $this->apiUser = new UserEntity();
        $this->apiUser->id = 1;
        $this->apiUser->username = 'Match API';
        $this->maverics = $this->team(10, 'Maverics');
        $this->owls = $this->team(11, 'Owls');
    }

    public function testReportTwoDaysAfterTheMatchTellsTheTeams(): void
    {
        $this->subscriber()->onMatchReported($this->reported(receivedAt: '2026-10-05 19:00:00 UTC'));

        self::assertSame('Match reported late: Maverics 3, Owls 1', $this->sent?->subject);
        self::assertSame(
            <<<'TEXT'
                The game server "Planet MoFo" reported this match 2 days after it ended:

                Maverics 3, Owls 1 (official match, played on 2026-10-03 18:00 UTC)

                A report normally arrives right after the match. Please check the result. If the match was not played like this, tell a league admin.

                https://league.example/matches/4711/show
                TEXT,
            $this->sent->content,
        );
    }

    public function testLateReportGoesToBothTeamsFromTheUserWhoEnteredTheMatch(): void
    {
        $this->subscriber()->onMatchReported($this->reported(receivedAt: '2026-10-05 19:00:00 UTC'));

        self::assertSame($this->apiUser, $this->sent?->sender);
        self::assertSame([$this->maverics, $this->owls], $this->sent->addressedTeams->toArray());
    }

    public function testReportRightAfterTheMatchTellsNobody(): void
    {
        $this->subscriber()->onMatchReported($this->reported(receivedAt: '2026-10-03 18:30:05 UTC'));

        self::assertNull($this->sent);
    }

    public function testReportExactlyOneDayAfterTheMatchTellsNobody(): void
    {
        $this->subscriber()->onMatchReported($this->reported(receivedAt: '2026-10-04 18:30:00 UTC'));

        self::assertNull($this->sent);
    }

    public function testReportLessThanTwoDaysLateCountsInHours(): void
    {
        // "1 days" would be wrong twice: in grammar, and by up to a day.
        $this->subscriber()->onMatchReported($this->reported(receivedAt: '2026-10-05 00:30:00 UTC'));

        self::assertStringContainsString('reported this match 30 hours after it ended', (string) $this->sent?->content);
    }

    public function testLateMatchOfThreeTeamsNamesAllOfThem(): void
    {
        $event = $this->reported(receivedAt: '2026-10-05 19:00:00 UTC');
        $ravens = $this->team(12, 'Ravens');
        $event->match->addResult($this->side($ravens, 2));

        $this->subscriber([$this->maverics, $this->owls, $ravens])->onMatchReported($event);

        self::assertSame('Match reported late: Maverics 3, Owls 1, Ravens 2', $this->sent?->subject);
    }

    public function testASideWithoutALeagueTeamIsNamedAfterItsColor(): void
    {
        $event = $this->reported(receivedAt: '2026-10-05 19:00:00 UTC');
        $event->match->results->first()->team = null;
        $event->match->results->first()->teamColor = 'red';

        $this->subscriber([$this->owls])->onMatchReported($event);

        self::assertSame('Match reported late: Red 3, Owls 1', $this->sent?->subject);
        self::assertStringContainsString('Red 3, Owls 1 (official match', $this->sent->content);
    }

    public function testARefusedReportNamesTheColorToo(): void
    {
        $this->subscriber([$this->owls])->onMatchReportRejected($this->rejected(receivedAt: '2026-10-12 19:00:00 UTC', redTeamId: null));

        self::assertSame('Match not stored: Red 3, Owls 1', $this->sent?->subject);
    }

    public function testLateReportOnlyGoesToTeamsThatCanBeWrittenTo(): void
    {
        // The same rule as the message form: a deactivated team, or one without members, is left out.
        $this->subscriber([$this->owls])->onMatchReported($this->reported(receivedAt: '2026-10-05 19:00:00 UTC'));

        self::assertSame([$this->owls], $this->sent?->addressedTeams->toArray());
    }

    public function testLateReportWithNoTeamToWriteToIsNotSent(): void
    {
        $this->subscriber([])->onMatchReported($this->reported(receivedAt: '2026-10-05 19:00:00 UTC'));

        self::assertNull($this->sent);
    }

    public function testRefusedReportTellsTheTeamsThatTheMatchIsNotStored(): void
    {
        $this->subscriber()->onMatchReportRejected($this->rejected(receivedAt: '2026-10-12 19:00:00 UTC'));

        self::assertSame('Match not stored: Maverics 3, Owls 1', $this->sent?->subject);
        self::assertSame(
            <<<'TEXT'
                The game server "Planet MoFo" reported this match 9 days after it ended:

                Maverics 3, Owls 1 (official match, played on 2026-10-03 18:00 UTC)

                A report older than 7 days points to a fault, so the match was not stored. If it was played like this, ask a referee to enter it.
                TEXT,
            $this->sent->content,
        );
    }

    public function testRefusedReportJustOverTheLimitDoesNotSayItCameWithinTheLimit(): void
    {
        // Rounded down to "7 days", the message would contradict its own next
        // sentence, which says that the limit is 7 days.
        $this->subscriber()->onMatchReportRejected($this->rejected(receivedAt: '2026-10-11 17:30:00 UTC'));

        self::assertStringContainsString('reported this match 7 days and 23 hours after it ended', (string) $this->sent?->content);
    }

    public function testLateReportOfTwoDaysAndOneHourCountsTheHour(): void
    {
        $this->subscriber()->onMatchReported($this->reported(receivedAt: '2026-10-05 19:30:00 UTC'));

        self::assertStringContainsString('reported this match 2 days and 1 hour after it ended', (string) $this->sent?->content);
    }

    public function testRefusedReportGoesToBothTeamsFromTheTechnicalUser(): void
    {
        $this->subscriber()->onMatchReportRejected($this->rejected(receivedAt: '2026-10-12 19:00:00 UTC'));

        self::assertSame($this->apiUser, $this->sent?->sender);
        self::assertSame([$this->maverics, $this->owls], $this->sent->addressedTeams->toArray());
    }

    public function testRefusedReportWithNoTeamToWriteToIsNotSent(): void
    {
        $this->subscriber([])->onMatchReportRejected($this->rejected(receivedAt: '2026-10-12 19:00:00 UTC'));

        self::assertNull($this->sent);
    }

    /**
     * @param list<TeamEntity>|null $canBeWrittenTo the teams the message form would accept; both by default
     */
    private function subscriber(?array $canBeWrittenTo = null): MatchReportNotificationSubscriber
    {
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('persist')->willReturnCallback(function (object $entity): void {
            $this->sent = $entity instanceof MessageEntity ? $entity : $this->sent;
        });

        $teamRepository = $this->createStub(TeamRepository::class);
        $teamRepository->method('findRecipientsByIds')->willReturn($canBeWrittenTo ?? [$this->maverics, $this->owls]);

        $router = $this->createStub(RouterInterface::class);
        $router->method('getContext')->willReturn(new RequestContext());
        $router->method('generate')->willReturn(self::MATCH_URL);

        return new MatchReportNotificationSubscriber(
            new MessageService($entityManager, $this->createStub(MessageRecipientRepository::class), $this->createStub(EventDispatcherInterface::class)),
            $teamRepository,
            new MatchApiRules(),
            new SiteUrlGenerator($router, 'https://league.test'),
        );
    }

    /**
     * Maverics 3, Owls 1: an official match of 30 minutes that started on 3 October at 18:00 UTC.
     */
    private function reported(string $receivedAt): MatchReportedEvent
    {
        $match = new MatchEntity($this->apiUser);
        $match->id = 4711;
        $match->timestamp = new DateTimeImmutable('2026-10-03 18:00:00 UTC');
        $match->duration = new DateInterval('PT30M');
        $match->type = MatchTypeEnum::OFFICIAL;
        $match->addResult($this->side($this->maverics, 3));
        $match->addResult($this->side($this->owls, 1));

        $receipt = new MatchReportEntity('6f1c0c1e-2a4b-4c8d-9e0f-1a2b3c4d5e6f', str_repeat('0', 64), $match, $this->server());
        $receipt->receivedAt = new DateTimeImmutable($receivedAt);

        return new MatchReportedEvent($match, $receipt);
    }

    private function rejected(string $receivedAt, ?int $redTeamId = 10): MatchReportRejectedEvent
    {
        return new MatchReportRejectedEvent(
            new ReportData(
                '6f1c0c1e-2a4b-4c8d-9e0f-1a2b3c4d5e6f',
                MatchTypeEnum::OFFICIAL,
                new DateTimeImmutable('2026-10-03 18:00:00 UTC'),
                1800,
                [new ReportTeamData('red', $redTeamId, 3, []), new ReportTeamData('green', 11, 1, [])],
            ),
            $this->server(),
            [10 => $this->maverics, 11 => $this->owls],
            $this->apiUser,
            new DateTimeImmutable($receivedAt),
        );
    }

    private function server(): ServerEntity
    {
        $server = new ServerEntity();
        $server->name = 'Planet MoFo';

        return $server;
    }

    private function team(int $id, string $name): TeamEntity
    {
        $team = new TeamEntity();
        $team->id = $id;
        $team->name = $name;
        $member = new UserEntity();
        $member->id = 100 + $id;
        $team->members->add($member);

        return $team;
    }

    private function side(TeamEntity $team, int $score): MatchResultEntity
    {
        $result = new MatchResultEntity();
        $result->team = $team;
        $result->score = $score;

        return $result;
    }
}
