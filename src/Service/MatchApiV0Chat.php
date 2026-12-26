<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\MatchApi\MatchReportResult;
use App\Enum\MatchTypeEnum;

/**
 * Puts what became of a match into words for the chat of the game. The old
 * plugin shows a text answer to everyone on the server, one message per line.
 */
final readonly class MatchApiV0Chat
{
    // The game cuts a message there: MessageLen in include/global.h, with its closing zero.
    // https://github.com/BZFlag-Dev/bzflag/blob/2.4/include/global.h
    private const int LINE_MAX_BYTES = 127;

    public function saved(MatchReportResult $result, string $askedType): string
    {
        // Everyone has read the rest the first time.
        if ($result->duplicate) {
            return 'This match was saved before. Nothing has changed.';
        }

        $scores = [];
        $ratings = [];
        foreach ($result->match->results as $side) {
            $scores[] = sprintf('%s %d', $side->sideName(), $side->score);
            if ($side->team !== null && $side->oldRating !== null && $side->newRating !== null) {
                $ratings[] = sprintf('%s: rating %d (%+d)', $side->sideName(), $side->newRating, $side->newRating - $side->oldRating);
            }
        }

        $sentences = [sprintf('Match saved: %s.', implode(', ', $scores)), ...$ratings];
        if ($askedType === MatchTypeEnum::OFFICIAL->value && $result->match->type !== MatchTypeEnum::OFFICIAL) {
            $sentences[] = 'It counts as a fun match: on no side did all players belong to the same league team.';
        }
        if ($result->warnings !== []) {
            $sentences[] = 'Not recorded, no account on the website: BZID ' . implode(', ', array_column($result->warnings, 'bzid'));
        }

        return $this->lines($sentences);
    }

    /**
     * @param list<string> $reasons
     */
    public function notSaved(array $reasons): string
    {
        return $this->lines(['The match was NOT saved.', ...$reasons]);
    }

    /**
     * @param list<string> $sentences
     */
    public function lines(array $sentences): string
    {
        $lines = [];
        foreach ($sentences as $sentence) {
            $line = '';
            foreach (explode(' ', (string) preg_replace('/\s+/u', ' ', $sentence)) as $word) {
                if ($line !== '' && strlen($line) + 1 + strlen($word) > self::LINE_MAX_BYTES) {
                    $lines[] = $line;
                    $line = '';
                }
                $line .= ($line === '' ? '' : ' ') . $word;
                // One word longer than a line. Cut between two characters, not inside one.
                while (strlen($line) > self::LINE_MAX_BYTES) {
                    $lines[] = $part = mb_strcut($line, 0, self::LINE_MAX_BYTES, 'UTF-8');
                    $line = substr($line, strlen($part));
                }
            }
            $lines[] = $line;
        }

        return implode("\n", array_filter($lines, static fn(string $line): bool => $line !== ''));
    }
}
