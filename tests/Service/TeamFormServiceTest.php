<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Dto\TeamMatchRowViewData;
use App\Entity\MatchEntity;
use App\Entity\MatchResultEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Enum\MatchTypeEnum;
use App\Repository\MatchParticipationRepository;
use App\Repository\MatchResultRepository;
use App\Repository\TeamRepository;
use App\Service\EloCalculator;
use App\Service\EloParameters;
use App\Service\RatingLineBuilder;
use App\Service\TeamFormService;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class TeamFormServiceTest extends TestCase
{
    private TeamEntity $team;
    /** @var array<int, TeamEntity> */
    private array $others = [];
    private int $nextMatchId = 100;

    protected function setUp(): void
    {
        $this->team = $this->team(1, 'Treutel-Olson');
        foreach ([2 => 'Kub-Rempel', 3 => 'Leffler-Stark', 4 => 'Corwin Ltd'] as $id => $name) {
            $this->others[$id] = $this->team($id, $name);
        }
    }

    public function testRecordCountsOnlyOfficialTwoTeamMatches(): void
    {
        $history = [
            $this->play('2026-07-04', [1 => 5, 2 => 3], ratings: [1200, 1220]),            // won
            $this->play('2026-07-11', [1 => 2, 3 => 4], ratings: [1220, 1205]),            // lost
            $this->play('2026-07-18', [1 => 4, 2 => 4], ratings: [1205, 1206]),            // drawn
            $this->play('2026-07-25', [1 => 6, 2 => 1], type: MatchTypeEnum::FUN),          // fun: not counted
            $this->play('2026-08-01', [1 => 6, 3 => 4, 4 => 1]),                            // 3 teams: not counted
            $this->play('2026-08-08', [1 => 3, 4 => 2], ratings: [1206, 1230]),            // won
        ];

        $view = $this->service($history)->getYourTeamViewData($this->team);

        self::assertSame(2, $view->record->won);
        self::assertSame(1, $view->record->drawn);
        self::assertSame(1, $view->record->lost);
        self::assertSame(4, $view->record->counted());
        self::assertSame(2, $view->record->notCountedTotal);
        // Newest played first.
        self::assertSame(3, $view->record->notCounted[0]['teamCount']);
        self::assertFalse($view->record->notCounted[0]['fun']);
        self::assertEquals(new DateTimeImmutable('2026-08-01 19:00 UTC'), $view->record->notCounted[0]['date']);
        self::assertSame(2, $view->record->notCounted[1]['teamCount']);
        self::assertTrue($view->record->notCounted[1]['fun']);
        self::assertSame(6, $view->totalMatches);
    }

    public function testRatingIsTheLastRatedStepAndFeedsTheLine(): void
    {
        $history = [
            $this->play('2026-07-04', [1 => 5, 2 => 3], ratings: [1200, 1220]),
            $this->play('2026-07-11', [1 => 2, 3 => 4], ratings: [1220, 1190]),
            $this->play('2026-07-25', [1 => 6, 2 => 1], type: MatchTypeEnum::FUN),
            $this->play('2026-08-08', [1 => 3, 4 => 2], ratings: [1190, 1260]),
        ];

        $view = $this->service($history)->getYourTeamViewData($this->team);

        self::assertSame(1260, $view->rating);
        self::assertSame(1200, $view->startRating);
        self::assertSame(3, $view->ratedMatches);
        self::assertNotNull($view->ratingLine);
        self::assertNotNull($view->ratingLineNarrow);
        self::assertSame(640, $view->ratingLine->width);
        self::assertSame(320, $view->ratingLineNarrow->width);
        self::assertSame(3, $view->ratingLine->steps());
        self::assertSame(60, $view->ratingLine->diff);
        self::assertSame(1190, $view->ratingLine->low['rating'] ?? null);
    }

    public function testLastThreeMatchesAreNewestPlayedFirst(): void
    {
        $history = [
            $this->play('2026-07-04', [1 => 5, 2 => 3], ratings: [1200, 1220]),
            $this->play('2026-07-11', [3 => 4, 1 => 2], ratings: [1220, 1205]),
            $this->play('2026-08-01', [1 => 6, 3 => 4, 4 => 1]),
            $this->play('2026-08-08', [1 => 3, 4 => 3], ratings: [1205, 1206]),
        ];

        $view = $this->service($history)->getYourTeamViewData($this->team);

        self::assertCount(TeamFormService::LAST_MATCHES, $view->lastMatches);
        [$drawn, $threeTeams, $lost] = $view->lastMatches;

        self::assertSame(TeamMatchRowViewData::OUTCOME_DRAWN, $drawn->outcome);
        self::assertSame(1, $drawn->change);
        self::assertSame(1206, $drawn->ratingAfter);
        self::assertSame([['id' => 4, 'name' => 'Corwin Ltd']], $drawn->opponents);

        self::assertSame(TeamMatchRowViewData::OUTCOME_PLACE, $threeTeams->outcome);
        self::assertSame(1, $threeTeams->place);
        self::assertSame(3, $threeTeams->teamCount);
        self::assertNull($threeTeams->otherScore);
        self::assertFalse($threeTeams->isRated());
        self::assertNull($threeTeams->change);
        self::assertSame(['Leffler-Stark', 'Corwin Ltd'], array_column($threeTeams->opponents, 'name'));

        // Recorded second, read from the team's side: lost 2:4.
        self::assertSame(TeamMatchRowViewData::OUTCOME_LOST, $lost->outcome);
        self::assertSame(2, $lost->ownScore);
        self::assertSame(4, $lost->otherScore);
        self::assertSame(2, $lost->place);
        self::assertSame(-15, $lost->change);
    }

    public function testTeamWithoutRatedMatchesStandsAtTheStartWithoutALine(): void
    {
        $view = $this->service([
            $this->play('2026-07-25', [1 => 6, 2 => 1], type: MatchTypeEnum::FUN),
        ])->getYourTeamViewData($this->team);

        self::assertSame(1200, $view->rating);
        self::assertSame(0, $view->ratedMatches);
        self::assertNull($view->ratingLine);
        self::assertNull($view->ratingLineNarrow);
        self::assertSame(0, $view->record->counted());
    }

    public function testOneRatedMatchIsASentenceNotALine(): void
    {
        $view = $this->service([
            $this->play('2026-07-04', [1 => 5, 2 => 3], ratings: [1200, 1225]),
        ])->getYourTeamViewData($this->team);

        self::assertSame(1225, $view->rating);
        self::assertSame(1, $view->ratedMatches);
        self::assertNull($view->ratingLine);
    }

    public function testEmptyHistory(): void
    {
        $view = $this->service([])->getYourTeamViewData($this->team);

        self::assertSame(1200, $view->rating);
        self::assertSame([], $view->lastMatches);
        self::assertSame(0, $view->totalMatches);
    }

    public function testRankAmongActiveTeams(): void
    {
        $history = [$this->play('2026-07-04', [1 => 5, 2 => 3], ratings: [1200, 1220])];

        // Kub-Rempel stands higher, Leffler-Stark lower, Corwin Ltd has no
        // rated match yet and stands at the start (1200).
        $view = $this->service($history, [1 => 1220, 2 => 1300, 3 => 1100])->getYourTeamViewData($this->team);

        self::assertSame(2, $view->rank);
        self::assertSame(4, $view->rankedTeams);
        self::assertSame(1, $view->teamId);
        self::assertSame('Treutel-Olson', $view->teamName);
    }

    /**
     * @param list<MatchResultEntity> $history
     * @param array<int, int> $latestRatings
     */
    private function service(array $history, array $latestRatings = []): TeamFormService
    {
        $matchResults = $this->createStub(MatchResultRepository::class);
        $matchResults->method('findTeamHistory')->willReturn($history);
        $matchResults->method('findLatestRatingsPerTeam')->willReturn($latestRatings);

        $teams = $this->createStub(TeamRepository::class);
        $teams->method('findAllActive')->willReturn([$this->team, ...array_values($this->others)]);

        return new TeamFormService(
            $matchResults,
            $teams,
            new EloCalculator(new EloParameters()),
            new RatingLineBuilder(),
            $this->createStub(MatchParticipationRepository::class),
        );
    }

    /**
     * One match in the team's history: the scores by team id in recorded
     * order; the ratings (old, new) of $this->team's result when it was rated.
     *
     * @param array<int, int> $scores
     * @param array{int, int}|null $ratings
     */
    private function play(
        string $date,
        array $scores,
        MatchTypeEnum $type = MatchTypeEnum::OFFICIAL,
        ?array $ratings = null,
    ): MatchResultEntity {
        $match = new MatchEntity(new UserEntity());
        $match->id = $this->nextMatchId++;
        $match->timestamp = new DateTimeImmutable($date . ' 19:00 UTC');
        $match->type = $type;

        $own = null;
        foreach ($scores as $teamId => $score) {
            $result = new MatchResultEntity();
            $result->team = $teamId === 1 ? $this->team : $this->others[$teamId];
            $result->score = $score;
            $match->addResult($result);
            if ($teamId === 1) {
                $own = $result;
            }
        }

        if ($ratings !== null) {
            [$own->oldRating, $own->newRating] = $ratings;
        }

        return $own;
    }

    private function team(int $id, string $name): TeamEntity
    {
        $team = new TeamEntity(new UserEntity());
        $team->id = $id;
        $team->name = $name;

        return $team;
    }
}
