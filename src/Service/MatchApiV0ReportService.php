<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\MatchApi\MatchReportResult;
use App\Entity\ServerEntity;
use App\Enum\MatchTypeEnum;
use App\Exception\MatchApiException;
use App\Repository\UserRepository;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\ParameterBag;

/**
 * Takes a match in the format from before the match API: a form with two sides
 * and the BZIDs of their players.
 *
 * It only translates. The report then passes the same checks and is stored the
 * same way as one in today's format, so there is one set of rules.
 *
 * The form has less to say than today's format. Nobody asked for the line-up
 * before the match, so the sides are worked out from who is in which team now.
 * The duration is always the time limit, also when the match ended early.
 *
 * The form also has the IP addresses of the players. Nobody here needs them,
 * so they are not read.
 *
 * Source of the format: https://github.com/allejo/LeagueOverseer/blob/release/leagueOverSeer.cpp
 */
#[WithMonologChannel('match_api')]
final readonly class MatchApiV0ReportService
{
    /** The plugin starts a match with two players on each side; this is what must be left of it. */
    private const int FUN_MATCH_MIN_PLAYERS = 2;
    private const int MAP_MAX_LENGTH = 100;
    private const int RECORDING_MAX_LENGTH = 255;

    public function __construct(
        private MatchApiRequestParser $parser,
        private MatchLineupService $lineupService,
        private MatchReportService $reportService,
        private UserRepository $userRepository,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @throws MatchApiException when the match cannot be stored
     */
    public function record(ParameterBag $form, ServerEntity $server, ?string $senderAddress): MatchReportResult
    {
        $type = $form->getString('matchType') === 'fm' ? MatchTypeEnum::FUN->value : $form->getString('matchType');
        $sides = [$this->side($form, 'teamOne'), $this->side($form, 'teamTwo')];
        $this->refuseEmptySides($sides, $type === MatchTypeEnum::OFFICIAL->value ? 1 : self::FUN_MATCH_MIN_PLAYERS);

        $teamIds = array_column($sides, 'team_id');
        if ($teamIds === [null, null] && $type === MatchTypeEnum::OFFICIAL->value) {
            // It was played, so it is kept. It cannot be rated: no league team took part.
            $type = MatchTypeEnum::FUN->value;
        } elseif ($teamIds[0] === $teamIds[1] && $type === MatchTypeEnum::FUN->value) {
            // Training within one team: its name would not tell the sides apart.
            $sides[0]['team_id'] = $sides[1]['team_id'] = null;
        }

        $minutes = $this->number($form->getString('duration'));
        $seconds = is_int($minutes) ? $minutes * 60 : $minutes;

        $report = $this->parser->checkReport([
            'id' => $this->id($form, $server),
            'type' => $type,
            'started_at' => $this->startedAt($form->getString('matchTime'), $seconds),
            'duration_seconds' => $seconds,
            'teams' => $sides,
            // Left out when there is none, as today's format has it.
            ...array_filter([
                'map' => $this->text($form->getString('mapPlayed'), self::MAP_MAX_LENGTH),
                'recording' => $this->text($form->getString('replayFile'), self::RECORDING_MAX_LENGTH),
            ], is_string(...)),
        ]);

        $this->noteForeignAddress($form, $server);

        return $this->reportService->record($report, $server, $senderAddress);
    }

    /**
     * The plugin reports a fun match somebody cancelled like one that was played
     * to its end. Only its players tell the two apart: the lists name those who
     * played long enough, and after a few minutes nobody has.
     *
     * @param list<array{players: list<array{bzid: string}>, guests: int, ...}> $sides
     */
    private function refuseEmptySides(array $sides, int $minPlayers): void
    {
        foreach ($sides as $side) {
            if (count($side['players']) + $side['guests'] < $minPlayers) {
                throw MatchApiException::validationFailed([MatchApiException::fieldError(
                    'teams',
                    sprintf('Each side needs %d or more players with a global login who played long enough.', $minPlayers),
                )]);
            }
        }
    }

    /**
     * Stored all the same: a server behind a router may know itself by another
     * name. But it can also mean that two servers share one token.
     */
    private function noteForeignAddress(ParameterBag $form, ServerEntity $server): void
    {
        $sent = explode(':', $form->getString('server'))[0] . ':' . $form->getString('port');
        if (strcasecmp($sent, $server->host . ':' . $server->port) !== 0) {
            $this->logger->warning('The token of game server {server} was used by a server that calls itself {address}', [
                'server' => $server->name,
                'address' => $sent,
            ]);
        }
    }

    /**
     * @return array{color: string, team_id: int|null, score: int|string, players: list<array{bzid: string}>, guests: int}
     */
    private function side(ParameterBag $form, string $prefix): array
    {
        $list = $form->getString($prefix . 'Players');
        $entries = $list === '' ? [] : array_unique(array_map(trim(...), explode(',', $list)));
        // Players without a global login have no BZID. All of them are one empty entry.
        $bzids = array_values(array_filter($entries, static fn(string $entry): bool => $entry !== ''));
        $guests = count($entries) - count($bzids);

        $known = [];
        // The parser refuses an entry that is no number. It never gets as far as the database.
        foreach ($this->userRepository->findBy(['bzbbId' => array_filter($bzids, ctype_digit(...))]) as $user) {
            $known[(string) $user->bzbbId] = $user;
        }

        return [
            'color' => strtolower($form->getString($prefix . 'Color')),
            'team_id' => $guests > 0
                ? null
                : $this->lineupService->leagueTeamOf(array_map(static fn(string $bzid) => $known[$bzid] ?? null, $bzids))?->id,
            'score' => $this->number($form->getString($prefix . 'Wins')),
            'players' => array_map(static fn(string $bzid): array => ['bzid' => $bzid], $bzids),
            'guests' => $guests,
        ];
    }

    /**
     * The format has no id for a match. A game server ends one match at a time, so
     * its address and that moment name the match, and the same report sent twice is
     * stored once. The token alone is not enough: servers may share one by mistake.
     */
    private function id(ParameterBag $form, ServerEntity $server): string
    {
        $hash = sha1(implode('|', [$server->id, $form->getString('server'), $form->getString('port'), $form->getString('matchTime')]));

        // The form of a version 5 UUID: https://www.rfc-editor.org/rfc/rfc9562#section-5.5
        return sprintf(
            '%s-%s-5%s-%x%s-%s',
            substr($hash, 0, 8),
            substr($hash, 8, 4),
            substr($hash, 13, 3),
            (hexdec($hash[16]) & 0x3) | 0x8,
            substr($hash, 17, 3),
            substr($hash, 20, 12),
        );
    }

    /**
     * The form has the end of the match, in UTC. A value that is no time is passed
     * on as it is: the parser refuses it like any other broken field.
     */
    private function startedAt(string $end, int|string $seconds): string
    {
        $utc = new DateTimeZone('UTC');
        $endedAt = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $end, $utc);
        // Written back, "31 February" is another day.
        if ($endedAt === false || $endedAt->format('Y-m-d H:i:s') !== $end) {
            return $end;
        }

        return $endedAt->modify(sprintf('-%d seconds', is_int($seconds) ? $seconds : 0))->format(DateTimeInterface::RFC3339);
    }

    /**
     * Anything but a whole number stays a text, and the parser refuses it.
     */
    private function number(string $value): int|string
    {
        return preg_match('/^\d{1,9}\z/', $value) === 1 ? (int) $value : $value;
    }

    /**
     * Cut to fit, not refused: the server does not send a match again because of a
     * file name. The database takes no characters outside the Basic Multilingual Plane.
     */
    private function text(string $value, int $maxLength): ?string
    {
        $text = (string) preg_replace('/[^\x{0000}-\x{FFFF}]/u', '', mb_scrub($value, 'UTF-8'));

        return trim($text) === '' ? null : mb_substr($text, 0, $maxLength);
    }
}
