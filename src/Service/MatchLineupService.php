<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\MatchApi\LineupData;
use App\Dto\MatchApi\ResolvedLineupTeam;
use App\Entity\TeamEntity;
use App\Entity\UserBanEntity;
use App\Entity\UserEntity;
use App\Enum\MatchTypeEnum;
use App\Exception\MatchApiException;
use App\Repository\UserBanRepository;
use App\Repository\UserRepository;
use DateTimeZone;
use Psr\Clock\ClockInterface;

/**
 * Works out what stands on each team colour of a game server: a league team,
 * or a plain colour.
 *
 * Players choose their colour on the server. The game server asks before it
 * starts the countdown and announces the answer, so players learn about a
 * problem while they can still fix it, and nobody gets a surprise after the
 * match.
 *
 * The rules:
 * - A colour is a league team when all its players are members of the same
 *   team. A single guest, or a player without a team, makes the side a plain
 *   colour. Plain colours exist because players asked for them, to have more
 *   activity in the league.
 * - Every player needs an account, on every kind of side: only then can
 *   everyone who played be recorded.
 * - A player banned from league matches cannot be in the line-up, on any
 *   side. Everyone on the server reads who, why, and until when.
 * - No league team plays an official match against itself. In a fun match it can, to
 *   train: its sides are plain colours then, as its name would not tell them apart.
 * - An official match needs at least one league team. A fun match can have any
 *   sides.
 */
final readonly class MatchLineupService
{
    public function __construct(
        private UserRepository $userRepository,
        private UserBanRepository $banRepository,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return list<ResolvedLineupTeam> one per colour, in the order of the request
     *
     * @throws MatchApiException with every problem of the lineup, not only the first one
     */
    public function resolve(LineupData $lineup): array
    {
        $users = $this->usersByBzid($lineup);
        $bans = $this->banRepository->findRunningByUsers(array_values($users), $this->clock->now());

        $errors = [];
        $resolved = [];
        /** @var array<string, true> $seen BZIDs met so far */
        $seen = [];

        foreach ($lineup->teams as $side) {
            $members = [];

            foreach ($side->players as $player) {
                $problem = null;
                $user = $users[$player->bzid] ?? null;

                if (isset($seen[$player->bzid])) {
                    $problem = ['duplicate_player', '%s is listed more than once.'];
                } elseif ($user === null) {
                    $problem = ['unknown_player', '%s has no account on the league website.'];
                }
                $seen[$player->bzid] = true;

                $ban = $user !== null && $problem === null ? ($bans[(int) $user->id] ?? null) : null;
                if ($ban !== null) {
                    $errors[] = $this->bannedPlayer($side->color, $player->bzid, $player->callsign, $player->label(), $ban);
                    continue;
                }

                if ($problem !== null) {
                    $errors[] = [
                        'code' => $problem[0],
                        'color' => $side->color,
                        'bzid' => $player->bzid,
                        'callsign' => $player->callsign,
                        'message' => sprintf($problem[1], $player->label()),
                    ];
                    continue;
                }

                $members[] = $user;
            }

            $resolved[] = new ResolvedLineupTeam($side->color, $this->leagueTeamOf($members));
        }

        // With a player nobody knows, the sides above are guesses. The players
        // fix that first; the rules about the sides are checked on the next try.
        if ($errors === [] && $lineup->type === MatchTypeEnum::OFFICIAL) {
            $errors = $this->officialMatchProblems($resolved);
        }

        if ($errors !== []) {
            throw MatchApiException::lineupRejected($errors);
        }

        return $lineup->type === MatchTypeEnum::FUN ? $this->withTrainingTeamsAsColors($resolved) : $resolved;
    }

    /**
     * The league team these players stand for: the one all of them are members of.
     *
     * @param list<UserEntity|null> $players null for somebody the website does not know
     */
    public function leagueTeamOf(array $players): ?TeamEntity
    {
        $team = $players[0]->team ?? null;
        foreach ($players as $player) {
            if ($player?->team !== $team) {
                return null;
            }
        }

        return $team;
    }

    /**
     * @param list<ResolvedLineupTeam> $resolved
     */
    private function hasLeagueTeam(array $resolved): bool
    {
        foreach ($resolved as $side) {
            if ($side->team !== null) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<ResolvedLineupTeam> $resolved
     *
     * @return array<int, non-empty-list<ResolvedLineupTeam>> the sides of each team that stands on two or more, by its id
     */
    private function teamsOnTwoColors(array $resolved): array
    {
        $sidesByTeam = [];
        foreach ($resolved as $side) {
            if ($side->team !== null) {
                $sidesByTeam[(int) $side->team->id][] = $side;
            }
        }

        return array_filter($sidesByTeam, static fn(array $sides): bool => count($sides) > 1);
    }

    /**
     * @param list<ResolvedLineupTeam> $resolved
     *
     * @return list<ResolvedLineupTeam>
     */
    private function withTrainingTeamsAsColors(array $resolved): array
    {
        $training = $this->teamsOnTwoColors($resolved);

        return array_map(
            static fn(ResolvedLineupTeam $side): ResolvedLineupTeam => isset($training[(int) $side->team?->id])
                ? new ResolvedLineupTeam($side->color, null)
                : $side,
            $resolved,
        );
    }

    /**
     * @param list<ResolvedLineupTeam> $resolved
     *
     * @return list<array<string, string>>
     */
    private function officialMatchProblems(array $resolved): array
    {
        if (!$this->hasLeagueTeam($resolved)) {
            return [[
                'code' => 'no_league_team',
                'message' => 'An official match needs at least one league team. No side is a league team.',
            ]];
        }

        $errors = [];
        foreach ($this->teamsOnTwoColors($resolved) as $sides) {
            $colors = array_map(static fn(ResolvedLineupTeam $side): string => $side->color, $sides);
            $errors[] = [
                'code' => 'same_team',
                'color' => $colors[1],
                'message' => sprintf(
                    '%s are both team %s. A team cannot play an official match against itself.',
                    ucfirst(implode(' and ', $colors)),
                    $sides[0]->team->name,
                ),
            ];
        }

        return $errors;
    }

    /**
     * The end in UTC, as the game server cannot know the reader's zone.
     *
     * @return array<string, string|null>
     */
    private function bannedPlayer(string $color, string $bzid, string $callsign, string $label, UserBanEntity $ban): array
    {
        $end = $ban->endsAt?->setTimezone(new DateTimeZone('UTC'));

        return [
            'code' => 'banned_player',
            'color' => $color,
            'bzid' => $bzid,
            'callsign' => $callsign,
            'message' => sprintf(
                '%s is banned from league matches %s: %s',
                $label,
                $end === null ? 'without an end' : 'until ' . $end->format('j M Y, H:i') . ' UTC',
                $ban->reason,
            ),
            'reason' => $ban->reason,
            'ends_at' => $end?->format('Y-m-d\\TH:i:s\\Z'),
        ];
    }

    /**
     * One query for all players of the lineup.
     *
     * @return array<string, UserEntity> BZID => user
     */
    private function usersByBzid(LineupData $lineup): array
    {
        $bzids = [];
        foreach ($lineup->teams as $side) {
            foreach ($side->players as $player) {
                $bzids[$player->bzid] = $player->bzid;
            }
        }

        $users = [];
        foreach ($this->userRepository->findBy(['bzbbId' => array_values($bzids)]) as $user) {
            $users[(string) $user->bzbbId] = $user;
        }

        return $users;
    }
}
