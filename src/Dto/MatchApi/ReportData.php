<?php

declare(strict_types=1);

namespace App\Dto\MatchApi;

use App\Enum\MatchTypeEnum;
use DateTimeImmutable;
use DateTimeInterface;

/**
 * A checked match report from a game server.
 */
final readonly class ReportData
{
    /**
     * @param string               $reportId        the game server's own id for this match (a UUID);
     *                                              every attempt to report the match has the same id
     * @param DateTimeImmutable    $startedAt       when the match started, in UTC
     * @param int                  $durationSeconds how long it was played, without pauses
     * @param list<ReportTeamData> $teams           the sides, in the order of the request
     * @param string|null          $map             the name of the map, when the server sent one
     * @param string|null          $recording       the file name of the recording on the game server;
     *                                              null when there is none
     */
    public function __construct(
        public string $reportId,
        public MatchTypeEnum $type,
        public DateTimeImmutable $startedAt,
        public int $durationSeconds,
        public array $teams,
        public ?string $map = null,
        public ?string $recording = null,
    ) {
    }

    /**
     * A hash of what the report says, to tell a repeated report from a different
     * report that uses the same id.
     *
     * Only the content counts. The order of the players of a side does not, and
     * neither do fields the website does not know: they never get here. The id
     * is left out, because it is what the fingerprint is compared under.
     */
    public function fingerprint(): string
    {
        $teams = [];
        foreach ($this->teams as $team) {
            $players = array_map(
                static fn(PlayerData $player): array => [$player->bzid, $player->callsign],
                $team->players,
            );
            sort($players);
            $teams[] = [$team->color, $team->teamId, $team->score, $players];
        }

        return hash('sha256', json_encode([
            $this->type->value,
            $this->startedAt->format(DateTimeInterface::ATOM),
            $this->durationSeconds,
            $this->map,
            $this->recording,
            $teams,
        ], JSON_THROW_ON_ERROR));
    }
}
