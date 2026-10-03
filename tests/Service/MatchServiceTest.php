<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\MatchEntity;
use App\Entity\MatchResultEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Enum\MatchTypeEnum;
use App\Repository\MatchRepository;
use App\Service\ListPaginator;
use App\Service\MatchRanking;
use App\Service\MatchService;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MatchServiceTest extends TestCase
{
    public function testGetViewDataExposesParticipants(): void
    {
        // 1. Mock dependencies
        $matchRepository = $this->createStub(MatchRepository::class);

        // 2. Setup Data
        $playerA = new UserEntity();
        $playerA->id = 10;
        $playerA->username = 'alpha';
        $playerB = new UserEntity();
        $playerB->id = 11;
        $playerB->username = 'bravo';

        $teamRed = new TeamEntity(new UserEntity());
        $teamRed->id = 1;
        $teamRed->name = 'Red Team';
        $teamBlue = new TeamEntity(new UserEntity());
        $teamBlue->id = 2;
        $teamBlue->name = 'Blue Team';

        $referee = new UserEntity();
        $referee->id = 3;
        $referee->username = 'referee1';
        $match = new MatchEntity($referee);
        $match->id = 42;

        $resultRed = new MatchResultEntity();
        $resultRed->team = $teamRed;
        $resultRed->score = 3;
        $resultRed->addParticipant($playerA);
        $resultRed->addParticipant($playerB);
        $match->addResult($resultRed);

        $resultBlue = new MatchResultEntity();
        $resultBlue->team = $teamBlue;
        $resultBlue->score = 1;
        $match->addResult($resultBlue);

        // 3. Execute
        $service = new MatchService(new MatchRanking(), $matchRepository, new ListPaginator());
        $viewData = $service->getViewData($match);

        // 4. Assert: participants are optional and mapped per team side
        $this->assertCount(2, $viewData->matchResults[0]->participants);
        $this->assertSame(10, $viewData->matchResults[0]->participants[0]->id);
        $this->assertSame('alpha', $viewData->matchResults[0]->participants[0]->name);
        $this->assertSame(11, $viewData->matchResults[0]->participants[1]->id);
        $this->assertSame('bravo', $viewData->matchResults[0]->participants[1]->name);
        $this->assertSame([], $viewData->matchResults[1]->participants);
    }

    public function testGetViewDataRanksTwoTeamsAndPicksTheWinner(): void
    {
        $viewData = $this->buildService()->getViewData($this->buildMatch([3, 1]));

        $this->assertSame([1, 2], array_map(fn($r) => $r->rank, $viewData->matchResults));
        $this->assertSame([true, false], array_map(fn($r) => $r->isWinner, $viewData->matchResults));
        $this->assertFalse($viewData->isDraw);
        $this->assertCount(1, $viewData->winners);
        $this->assertSame('Team 1', $viewData->winners[0]->teamName);
    }

    public function testGetViewDataSharesRanksForTiedScoresWithManyTeams(): void
    {
        // Recorded order is preserved; ranking follows standard competition ranking (1, 1, 3, 4).
        $viewData = $this->buildService()->getViewData($this->buildMatch([-2, 1, -6, 1]));

        $this->assertSame([3, 1, 4, 1], array_map(fn($r) => $r->rank, $viewData->matchResults));
        $this->assertSame([false, true, false, true], array_map(fn($r) => $r->isWinner, $viewData->matchResults));
        $this->assertFalse($viewData->isDraw);
        $this->assertSame(['Team 2', 'Team 4'], array_map(fn($r) => $r->teamName, $viewData->winners));
    }

    public function testGetViewDataDetectsDrawWithoutWinners(): void
    {
        $viewData = $this->buildService()->getViewData($this->buildMatch([2, 2, 2]));

        $this->assertTrue($viewData->isDraw);
        $this->assertSame([], $viewData->winners);
        $this->assertSame([1, 1, 1], array_map(fn($r) => $r->rank, $viewData->matchResults));
        $this->assertSame([false, false, false], array_map(fn($r) => $r->isWinner, $viewData->matchResults));
    }

    public function testGetViewDataWithoutResultsIsNeitherDrawNorWon(): void
    {
        $viewData = $this->buildService()->getViewData($this->buildMatch([]));

        $this->assertSame([], $viewData->matchResults);
        $this->assertSame([], $viewData->winners);
        $this->assertFalse($viewData->isDraw);
    }

    /**
     * The classic 2-team draw is the most common real-world case in a CTF league.
     */
    /** @param list<int> $scores */
    #[DataProvider('provideTwoTeamDraws')]
    public function testGetViewDataDetectsTwoTeamDraws(array $scores): void
    {
        $viewData = $this->buildService()->getViewData($this->buildMatch($scores));

        $this->assertTrue($viewData->isDraw);
        $this->assertSame([], $viewData->winners);
        $this->assertSame([1, 1], array_map(fn($r) => $r->rank, $viewData->matchResults));
        $this->assertSame([false, false], array_map(fn($r) => $r->isWinner, $viewData->matchResults));
    }

    public static function provideTwoTeamDraws(): iterable
    {
        yield 'scoreless draw' => [[0, 0]];
        yield 'played-out draw' => [[2, 2]];
        yield 'negative draw' => [[-3, -3]];
    }

    public function testGetViewDataWithSingleResultHasNoWinner(): void
    {
        // The form demands two teams (MatchEditType::MIN_TEAMS), but the service must
        // not crown a winner without an opponent.
        $viewData = $this->buildService()->getViewData($this->buildMatch([5]));

        $this->assertFalse($viewData->isDraw);
        $this->assertSame([], $viewData->winners);
        $this->assertSame([1], array_map(fn($r) => $r->rank, $viewData->matchResults));
        $this->assertSame([false], array_map(fn($r) => $r->isWinner, $viewData->matchResults));
    }

    public function testGetViewDataExposesLastEditorAndEditTime(): void
    {
        $editor = new UserEntity();
        $editor->id = 5;
        $editor->username = 'referee';
        $editedAt = new DateTimeImmutable('2026-07-16 10:30:00');

        $match = $this->buildMatch([3, 1]);
        $match->setLastModifiedBy($editor);
        $match->setLastModifiedAt($editedAt);

        $viewData = $this->buildService()->getViewData($match);

        $this->assertSame(5, $viewData->lastModifiedBy?->id);
        $this->assertSame('referee', $viewData->lastModifiedBy?->name);
        $this->assertSame($editedAt, $viewData->lastModifiedAt);
    }

    public function testGetViewDataExposesWhoEnteredTheMatchAndWhen(): void
    {
        $enteredAt = new DateTimeImmutable('2026-09-27 19:41:00 UTC');
        $enterer = new UserEntity();
        $enterer->id = 9;
        $enterer->username = 'nth_degree';

        $viewData = $this->buildService()->getViewData($this->buildMatch([3, 1], enterer: $enterer, enteredAt: $enteredAt));

        $this->assertSame(9, $viewData->createdBy->id);
        $this->assertSame('nth_degree', $viewData->createdBy->name);
        $this->assertSame($enteredAt, $viewData->createdAt);
    }

    public function testGetViewDataWithoutEditorExposesNullEditorAndTime(): void
    {
        // Legacy or API-entered matches know no editor.
        $viewData = $this->buildService()->getViewData($this->buildMatch([3, 1]));

        $this->assertNull($viewData->lastModifiedBy);
        $this->assertNull($viewData->lastModifiedAt);
    }

    public function testGetViewDataCarriesTheStoredRatingsThrough(): void
    {
        $match = $this->buildMatch([3, 1]);
        $results = $match->results->toArray();
        $results[0]->oldRating = 1200;
        $results[0]->newRating = 1225;

        $viewData = $this->buildService()->getViewData($match);

        // Rated row: both ratings and the derived signed change.
        $this->assertSame(1200, $viewData->matchResults[0]->oldRating);
        $this->assertSame(1225, $viewData->matchResults[0]->newRating);
        $this->assertSame(25, $viewData->matchResults[0]->ratingChange());
        // Legacy/unrated row: null passes through as null, not as a fake zero.
        $this->assertNull($viewData->matchResults[1]->oldRating);
        $this->assertNull($viewData->matchResults[1]->newRating);
        $this->assertNull($viewData->matchResults[1]->ratingChange());
    }

    private function buildService(): MatchService
    {
        return new MatchService(
            new MatchRanking(),
            $this->createStub(MatchRepository::class),
            new ListPaginator(),
        );
    }

    /** @param list<int> $scores one entry per team, in recorded order */
    private function buildMatch(
        array $scores,
        MatchTypeEnum $type = MatchTypeEnum::OFFICIAL,
        ?UserEntity $enterer = null,
        ?DateTimeImmutable $enteredAt = null,
    ): MatchEntity {
        $enterer ??= new UserEntity();
        $enterer->id ??= 3;
        $enterer->username ??= 'referee1';
        $match = new MatchEntity($enterer, $enteredAt ?? new DateTimeImmutable('2026-07-15 18:00:00 UTC'));
        $match->id = 7;
        $match->type = $type;

        foreach ($scores as $index => $score) {
            $team = new TeamEntity(new UserEntity());
            $team->id = $index + 1;
            $team->name = 'Team ' . ($index + 1);

            $result = new MatchResultEntity();
            $result->team = $team;
            $result->score = $score;
            $match->addResult($result);
        }

        return $match;
    }

    public function testGetViewDataExposesTheMatchType(): void
    {
        $this->assertSame(MatchTypeEnum::OFFICIAL, $this->buildService()->getViewData($this->buildMatch([3, 1]))->type);
        $this->assertSame(MatchTypeEnum::FUN, $this->buildService()->getViewData($this->buildMatch([3, 1], MatchTypeEnum::FUN))->type);
    }

    public function testAddParticipantIsIdempotent(): void
    {
        $player = new UserEntity();
        $player->username = 'alpha';

        $result = new MatchResultEntity();
        $result->addParticipant($player);
        $result->addParticipant($player);

        $this->assertCount(1, $result->participations);
        $this->assertSame([$player], $result->getParticipants());

        $result->removeParticipant($player);
        $this->assertCount(0, $result->participations);
        $this->assertSame([], $result->getParticipants());
    }

    public function testRemovedParticipationKeepsItsBackReferenceForTheAuditListener(): void
    {
        // orphanRemoval deletes the row on flush; MatchEntityListener still needs
        // the matchResult link to stamp the parent match for the player change.
        $player = new UserEntity();
        $player->username = 'alpha';

        $result = new MatchResultEntity();
        $result->addParticipant($player);
        $participation = $result->participations->first();

        $result->removeParticipant($player);

        $this->assertSame($result, $participation->matchResult);
    }
}
