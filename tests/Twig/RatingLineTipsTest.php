<?php

declare(strict_types=1);

namespace App\Tests\Twig;

use App\Dto\TeamMatchRowViewData;
use App\Dto\TeamRecordViewData;
use App\Dto\YourTeamViewData;
use App\Service\RatingLineBuilder;
use DateTimeImmutable;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Twig\Environment;

/**
 * The rating line's tooltip texts (templates/pages/home/_rating_line.html.twig)
 * for results the fixtures do not hold: a match with a single result and one
 * of several teams.
 */
final class RatingLineTipsTest extends KernelTestCase
{
    public function testEveryOutcomeHasItsWords(): void
    {
        $rows = [
            $this->row(11, 'single', 1210, teamCount: 1, opponents: []),
            $this->row(12, 'place', 1190, teamCount: 3, opponents: [['id' => 2, 'name' => 'A & B', 'color' => null], ['id' => 3, 'name' => 'C', 'color' => null]], place: 2),
        ];
        $lines = new RatingLineBuilder()->buildSizes(1200, [
            ['date' => new DateTimeImmutable('2026-12-01'), 'rating' => 1210],
            ['date' => new DateTimeImmutable('2026-12-02'), 'rating' => 1190],
        ]);
        $team = new YourTeamViewData(1, 'Team', 1190, 1200, null, 0, new TeamRecordViewData(0, 0, 0, [], 0), 2, $lines, [], 2, $rows);

        $html = static::getContainer()->get(Environment::class)->render('pages/home/_rating_line.html.twig', ['yourTeam' => $team]);

        $tips = json_decode((string) new Crawler($html)->filter('figure.rline')->attr('data-tips'), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame([
            '#11 · Only one result recorded · +10, now 1210',
            '#12 · 2nd of 3 with A & B and C · −20, now 1190',
        ], $tips);
    }

    /** @param list<array{id: int|null, name: string, color: string|null}> $opponents */
    private function row(int $id, string $outcome, int $after, int $teamCount, array $opponents, int $place = 1): TeamMatchRowViewData
    {
        return new TeamMatchRowViewData($id, new DateTimeImmutable(), $outcome, $place, $teamCount, 5, null, $opponents, false, null, $after);
    }
}
