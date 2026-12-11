<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\MatchResultViewData;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The match page's result as a sentence, for any number of teams
 * (design/daylight README "Match headline from four teams on"). Two and three
 * teams name every team. From four on a list of every team blurred names with
 * commas and "and", so a team is named only where it holds its place alone,
 * or where two share the win; otherwise the teams are counted. The score
 * never breaks across lines. The same rules as the reference's headline()
 * in design/_tools/build.py.
 */
final readonly class MatchHeadline
{
    public function __construct(
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @param list<MatchResultViewData> $results in any order
     * @return string|null safe HTML (names escaped); null for fewer than two teams
     */
    public function html(array $results): ?string
    {
        $teams = count($results);
        if ($teams < 2) {
            return null;
        }

        // Highest score first; a stable sort keeps the recorded order among equals.
        usort($results, static fn (MatchResultViewData $a, MatchResultViewData $b): int => $b->score <=> $a->score);
        $scores = array_map(static fn (MatchResultViewData $r): int => $r->score, $results);
        $names = array_map(static fn (MatchResultViewData $r): string => '<span class="nobr">' . htmlspecialchars($r->teamName) . '</span>', $results);
        $top = count(array_keys($scores, $scores[0], true));

        if ($teams > 3) {
            if ($top === $teams) {
                return $this->say('all_drew', ['count' => $teams, 'score' => self::number($scores[0])]);
            }
            $behind = $teams - $top;
            $rest = $behind === 1 ? $names[$top] : $this->say('other_teams', ['count' => $behind]);
            if ($top === 2) {
                return $this->say('two_shared_ahead', ['first' => $names[0], 'second' => $names[1], 'score' => self::score([$scores[0], $scores[1]]), 'rest' => $rest]);
            }
            if ($top > 2) {
                return $this->say('many_shared_ahead', ['count' => $top, 'score' => self::score([$scores[0], $scores[$top]]), 'rest' => $rest]);
            }
            $second = count(array_keys($scores, $scores[1], true)) === 1;

            return $second
                ? $this->say('won_ahead_named', ['winner' => $names[0], 'second' => $names[1], 'score' => self::score([$scores[0], $scores[1]]), 'others' => $this->say('other_teams', ['count' => $teams - 2])])
                : $this->say('won_ahead_counted', ['winner' => $names[0], 'score' => self::score([$scores[0], $scores[1]]), 'others' => $this->say('other_teams', ['count' => $teams - 1])]);
        }

        if ($top === $teams) {
            return $this->say('drew', ['teams' => $this->list($names), 'score' => self::score($scores)]);
        }
        if ($top > 1) {
            return $this->say('shared', ['teams' => $this->list(array_slice($names, 0, $top)), 'score' => self::score($scores, true)]);
        }
        if ($teams === 2) {
            return $this->say('beat', ['winner' => $names[0], 'loser' => $names[1], 'score' => self::score($scores)]);
        }

        return $this->say('won_ahead', ['winner' => $names[0], 'others' => $this->list(array_slice($names, 1)), 'score' => self::score($scores, true)]);
    }

    /** @param array<string, string|int> $parameters */
    private function say(string $key, array $parameters): string
    {
        return $this->translator->trans('match.headline.' . $key, $parameters);
    }

    /** "A and B", "A, B and C". @param list<string> $names */
    private function list(array $names): string
    {
        $last = array_pop($names);

        return $names === [] ? $last : implode(', ', $names) . ' ' . $this->translator->trans('home.your_team.and') . ' ' . $last;
    }

    /** "5–3" or "(6–4–1)", on one line. @param list<int> $scores */
    private static function score(array $scores, bool $brackets = false): string
    {
        $text = implode('–', array_map(self::number(...), $scores));

        return '<span class="nobr">' . ($brackets ? '(' . $text . ')' : $text) . '</span>';
    }

    /** A real minus, as everywhere a number can be negative. */
    private static function number(int $value): string
    {
        return $value < 0 ? "\u{2212}" . abs($value) : (string) $value;
    }
}
