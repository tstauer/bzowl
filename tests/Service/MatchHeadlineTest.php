<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Dto\MatchResultViewData;
use App\Service\MatchHeadline;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The match page's result as a sentence (design/daylight README "Match
 * headline from four teams on"): the same cases as the reference's
 * design/_tools/test_pages.py. Two and three teams name every team; from four
 * on a team is named where it holds its place alone or where two share the
 * win, else the teams are counted.
 */
final class MatchHeadlineTest extends KernelTestCase
{
    private const array NAMES = ['Treutel-Olson', 'Leffler-Stark', 'Wilkinson, Swift and Fadel', 'Corwin Ltd', 'Abbott, Dach and Marquardt', 'Kub-Rempel'];

    /** @return iterable<string, array{list<int>, string}> */
    public static function cases(): iterable
    {
        yield 'six teams name the winner, the runner-up and the rest' => [[9, 7, 5, 3, 3, 0], 'Treutel-Olson won 9–7 ahead of Leffler-Stark and 4 other teams'];
        yield 'four teams, the second wins' => [[4, 6, 2, 1], 'Leffler-Stark won 6–4 ahead of Treutel-Olson and 2 other teams'];
        yield 'three teams name every team' => [[6, 4, 1], 'Treutel-Olson won ahead of Leffler-Stark and Wilkinson, Swift and Fadel (6–4–1)'];
        yield 'two teams' => [[5, 3], 'Treutel-Olson beat Leffler-Stark 5–3'];
        yield 'a shared second place is counted' => [[9, 7, 7, 3, 3, 0], 'Treutel-Olson won 9–7 ahead of 5 other teams'];
        yield 'two teams sharing the win are named' => [[9, 9, 5, 3, 3, 0], 'Treutel-Olson and Leffler-Stark shared the win 9–9 ahead of 4 other teams'];
        yield 'more sharing the win, one behind is named' => [[3, 3, 3, 3, 3, 0], '5 teams shared the win 3–0 ahead of Kub-Rempel'];
        yield 'more sharing the win, several behind' => [[5, 5, 5, 2, 1, 0], '3 teams shared the win 5–2 ahead of 3 other teams'];
        yield 'all teams level' => [[3, 3, 3, 3, 3, 3], 'All 6 teams drew, 3 each'];
        yield 'two teams drew' => [[4, 4], 'Treutel-Olson and Leffler-Stark drew 4–4'];
        yield 'three teams, two share the win' => [[6, 6, 1], 'Treutel-Olson and Leffler-Stark shared the win (6–6–1)'];
        yield 'a negative score keeps its minus' => [[2, -1], 'Treutel-Olson beat Leffler-Stark 2–−1'];
    }

    /** @param list<int> $scores */
    #[DataProvider('cases')]
    public function testTheSentence(array $scores, string $expected): void
    {
        $html = $this->headline()->html($this->results($scores));

        self::assertNotNull($html);
        self::assertSame($expected, html_entity_decode(strip_tags($html)));
    }

    public function testTheScoreNeverBreaksAndNamesAreEscaped(): void
    {
        $results = $this->results([5, 3]);
        $results[0] = new MatchResultViewData(1, '<b>&Co</b>', 5, null);

        $html = $this->headline()->html($results);

        self::assertStringContainsString('<span class="nobr">5–3</span>', (string) $html);
        self::assertStringContainsString('&lt;b&gt;&amp;Co&lt;/b&gt;', (string) $html);
    }

    public function testOneResultHasNoSentence(): void
    {
        self::assertNull($this->headline()->html($this->results([5])));
    }

    private function headline(): MatchHeadline
    {
        return new MatchHeadline(static::getContainer()->get(TranslatorInterface::class));
    }

    /**
     * @param list<int> $scores
     * @return list<MatchResultViewData>
     */
    private function results(array $scores): array
    {
        return array_map(
            static fn (int $score, int $i): MatchResultViewData => new MatchResultViewData($i + 1, self::NAMES[$i], $score, null),
            $scores,
            array_keys($scores),
        );
    }
}
