<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Dto\TeamMatchRowViewData;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Twig\Environment;

/**
 * The last match in the short "Your team" on the home page: the outcome in a
 * few words, for any number of teams (templates/components/team_match.html.twig).
 */
final class ShortMatchOutcomeTest extends KernelTestCase
{
    /** @param int|null $change null for a match that was not rated */
    #[DataProvider('lastMatches')]
    public function testTheLastMatchInALine(string $expected, string $outcome, int $place, int $teams, ?int $otherScore, ?int $change): void
    {
        $row = new TeamMatchRowViewData(
            matchId: 1,
            timestamp: new DateTimeImmutable('2026-09-27'),
            outcome: $outcome,
            place: $place,
            teamCount: $teams,
            ownScore: 3,
            otherScore: $otherScore,
            opponents: [],
            fun: false,
            change: $change,
            ratingAfter: $change === null ? null : 1200 + $change,
        );

        $line = static::getContainer()->get(Environment::class)
            ->createTemplate("{% import 'components/team_match.html.twig' as team_match %}{{ team_match.last(row) }}")
            ->render(['row' => $row]);

        self::assertSame($expected, trim((string) preg_replace('/\s+/', ' ', strip_tags($line))));
    }

    /** @return iterable<string, array{string, string, int, int, int|null, int|null}> */
    public static function lastMatches(): iterable
    {
        yield 'won' => ['Last match: won 3:1, +14', TeamMatchRowViewData::OUTCOME_WON, 1, 2, 1, 14];
        yield 'lost' => ['Last match: lost 3:5, −12', TeamMatchRowViewData::OUTCOME_LOST, 2, 2, 5, -12];
        yield 'drawn' => ['Last match: drawn 3:3, ±0', TeamMatchRowViewData::OUTCOME_DRAWN, 1, 2, 3, 0];
        yield 'fun match' => ['Last match: won 3:1, not rated', TeamMatchRowViewData::OUTCOME_WON, 1, 2, 1, null];
        yield 'three teams' => ['Last match: 2nd of 3, not rated', TeamMatchRowViewData::OUTCOME_PLACE, 2, 3, null, null];
        yield 'only one result' => ['Last match: only one result recorded', TeamMatchRowViewData::OUTCOME_SINGLE, 1, 1, null, null];
    }
}
