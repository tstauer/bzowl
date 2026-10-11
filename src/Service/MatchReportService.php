<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\MatchApi\MatchReportResult;
use App\Dto\MatchApi\PlayerData;
use App\Dto\MatchApi\ReportData;
use App\Entity\MatchEntity;
use App\Entity\MatchReportEntity;
use App\Entity\MatchResultEntity;
use App\Entity\ServerEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Enum\UserStatusEnum;
use App\Event\MatchReportedEvent;
use App\Event\MatchReportRejectedEvent;
use App\Exception\MatchApiException;
use App\Repository\MatchReportRepository;
use App\Repository\TeamRepository;
use App\Repository\UserRepository;
use DateInterval;
use DateTimeImmutable;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Throwable;

/**
 * Stores a match a game server reported, the way a referee would enter it:
 * one result per team, the players of each side, and the ratings.
 *
 * The teams come from the report as they were when the match started (the
 * lineup check answered them). Looking them up again by player would lose a
 * played match when someone left their team in the meantime.
 */
final readonly class MatchReportService
{
    /**
     * Every match needs the user who entered it. Matches from game servers are
     * entered by this one technical user, found by a BZID no player can have
     * (real BZIDs are numbers).
     */
    public const string API_USER_BZID = 'match-api';
    public const string API_USER_NAME = 'Match API';

    public function __construct(
        private MatchReportRepository $reportRepository,
        private TeamRepository $teamRepository,
        private UserRepository $userRepository,
        private MatchRatingService $matchRatingService,
        private MatchApiRules $rules,
        private EntityManagerInterface $entityManager,
        private EventDispatcherInterface $eventDispatcher,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @param string|null $senderAddress where the request came from; kept with the receipt
     *
     * @throws MatchApiException when the report cannot be stored; the code says why
     */
    public function record(ReportData $report, ServerEntity $server, ?string $senderAddress): MatchReportResult
    {
        // A game server repeats a report when it got no answer. The first attempt
        // may have been stored all the same, so the second one must change nothing.
        $known = $this->reportRepository->findOneBy(['reportId' => $report->reportId]);
        if ($known !== null) {
            // The same id with other content is not a repeat. It must fail loudly:
            // answering it with the first match would tell the server that a match
            // was stored which the website never saw.
            if (!hash_equals($known->contentHash, $report->fingerprint())) {
                throw MatchApiException::reportConflict();
            }
            // An admin deleted the match. A late repeat must not bring it back.
            if ($known->match === null) {
                throw MatchApiException::matchDeleted();
            }

            return new MatchReportResult($known->match, duplicate: true, warnings: $this->warningsOfStored($report, $known->match));
        }

        $teams = $this->teamsById($report);
        $users = $this->usersByBzid($report);

        $errors = [];
        $warnings = [];
        /** @var array<string, int> $sideOf BZID => index of the side the player is on */
        $sideOf = [];
        /** @var array<int, list<UserEntity>> $participants per side */
        $participants = [];

        foreach ($report->teams as $index => $side) {
            if ($side->teamId === null) {
                // The specification allows a plain colour as a side. A result on the
                // website still needs a league team, and the match pages cannot show a
                // side without one. Until they can, say so instead of storing half a match.
                $errors[] = MatchApiException::fieldError(
                    sprintf('teams[%d].team_id', $index),
                    'A side without a league team cannot be stored yet.',
                );
            } elseif (!isset($teams[$side->teamId])) {
                $errors[] = MatchApiException::fieldError(sprintf('teams[%d].team_id', $index), 'There is no team with this id.');
            }

            $participants[$index] = [];
            foreach ($side->players as $playerIndex => $player) {
                if (isset($sideOf[$player->bzid])) {
                    if ($sideOf[$player->bzid] !== $index) {
                        $errors[] = MatchApiException::fieldError(
                            sprintf('teams[%d].players[%d].bzid', $index, $playerIndex),
                            sprintf('%s is listed on two sides.', $player->label()),
                        );
                    }
                    continue;
                }
                $sideOf[$player->bzid] = $index;

                $user = $users[$player->bzid] ?? null;
                if ($user === null) {
                    // The match was played; one player the website does not know
                    // must not cost the teams their result.
                    $warnings[] = $this->unknownPlayer($side->color, $player);
                    continue;
                }
                $participants[$index][] = $user;
            }
        }

        if ($errors !== []) {
            throw MatchApiException::validationFailed($errors);
        }

        $receivedAt = DateTimeImmutable::createFromInterface($this->clock->now());
        $endedAt = $report->startedAt->modify(sprintf('+%d seconds', $report->durationSeconds));
        // After the lookup of a repeat above: a stored report can be repeated however old it is.
        if ($this->rules->isTooOld($endedAt, $receivedAt)) {
            // The only trace for an admin: nothing of this match reaches the database.
            $this->logger->warning('Match report {report} of game server {server} refused: the match ended more than {limit} ago', [
                'report' => $report->reportId,
                'server' => $server->name,
                'limit' => $this->rules->maxReportAgeInWords(),
                'sender' => $senderAddress,
            ]);
            $this->announce(new MatchReportRejectedEvent($report, $server, $teams, $this->apiUser(), $receivedAt));

            throw MatchApiException::validationFailed([MatchApiException::fieldError(
                'started_at',
                sprintf(
                    'The match ended more than %s ago. A report this old points to a fault and is not stored.',
                    $this->rules->maxReportAgeInWords(),
                ),
            )]);
        }

        $match = new MatchEntity($this->apiUser());
        $match->timestamp = $report->startedAt;
        $match->duration = $this->duration($report->durationSeconds);
        $match->type = $report->type;

        foreach ($report->teams as $index => $side) {
            $result = new MatchResultEntity();
            $result->team = $teams[$side->teamId];
            $result->score = $side->score;
            $result->teamColor = $side->color;
            foreach ($participants[$index] as $user) {
                $result->addParticipant($user);
            }
            $match->addResult($result);
        }

        // Rates the match and replays every later match it can affect: a report
        // that arrives late lands in the middle of the rating history.
        $this->matchRatingService->applyRatings($match);

        $receipt = new MatchReportEntity($report->reportId, $report->fingerprint(), $match, $server);
        $receipt->senderAddress = $senderAddress;
        $receipt->receivedAt = $receivedAt;
        $receipt->map = $report->map;
        $receipt->recording = $report->recording;

        $this->entityManager->persist($match);
        $this->entityManager->persist($receipt);

        try {
            // One transaction for the match and its receipt. When another request
            // stored the same report since the lookup above, the unique id of the
            // receipt fails here and nothing of this match is written: the database
            // picks the winner, not a check that two requests can both pass.
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException $exception) {
            // Only "this report is stored by now" is a reason to send it again.
            // Any other duplicate is a failure of the website and must look like one.
            if (!$this->reportRepository->isStored($report->reportId)) {
                throw $exception;
            }
            throw MatchApiException::reportInProgress();
        }

        $this->logger->info('Match {match} reported by game server {server}', [
            'match' => $match->id,
            'server' => $server->name,
            'report' => $report->reportId,
            'warnings' => count($warnings),
        ]);
        $this->announce(new MatchReportedEvent($match, $receipt));

        return new MatchReportResult($match, duplicate: false, warnings: $warnings);
    }

    /**
     * The warnings of a report that is stored already: the players it names who
     * are not in the match. The server repeats a report because the first answer
     * never arrived, so the repeat has to say again who was left out.
     *
     * @return list<array<string, string>>
     */
    private function warningsOfStored(ReportData $report, MatchEntity $match): array
    {
        $recorded = [];
        foreach ($match->results as $result) {
            foreach ($result->participations as $participation) {
                $recorded[(string) $participation->user?->bzbbId] = true;
            }
        }

        $warnings = [];
        foreach ($report->teams as $side) {
            foreach ($side->players as $player) {
                if (!isset($recorded[$player->bzid])) {
                    $warnings[] = $this->unknownPlayer($side->color, $player);
                    // Named twice in the report, warned about once.
                    $recorded[$player->bzid] = true;
                }
            }
        }

        return $warnings;
    }

    /**
     * @return array<string, string>
     */
    private function unknownPlayer(string $color, PlayerData $player): array
    {
        return [
            'code' => 'unknown_player',
            'color' => $color,
            'bzid' => $player->bzid,
            'callsign' => $player->callsign,
            'message' => sprintf('%s has no account on the league website and was not recorded.', $player->label()),
        ];
    }

    /**
     * What the game server is told is settled by now: the match is stored, or
     * refused. A listener that fails must not turn that into a server error.
     */
    private function announce(object $event): void
    {
        try {
            $this->eventDispatcher->dispatch($event);
        } catch (Throwable $exception) {
            $this->logger->error('A listener of {event} failed', ['event' => $event::class, 'exception' => $exception]);
        }
    }

    /**
     * The played time as hours, minutes, and seconds: the match page shows the
     * hours and minutes of the interval, so 1800 seconds must become 30 minutes.
     */
    private function duration(int $seconds): DateInterval
    {
        return new DateTimeImmutable('@0')->diff(new DateTimeImmutable('@' . $seconds));
    }

    private function apiUser(): UserEntity
    {
        $user = $this->userRepository->findOneBy(['bzbbId' => self::API_USER_BZID]);
        if ($user !== null) {
            return $user;
        }

        $user = new UserEntity();
        $user->bzbbId = self::API_USER_BZID;
        $user->username = $this->freeUsername();
        // Not a player: nobody logs in as the API, and the player lists leave it out.
        $user->status = UserStatusEnum::LOGIN_DISABLED;
        $this->entityManager->persist($user);

        return $user;
    }

    /**
     * User names are unique, and players bring theirs from the forum they log in
     * with. A player who is called like the technical user must not block every report.
     */
    private function freeUsername(): string
    {
        $name = self::API_USER_NAME;
        for ($number = 2; $this->userRepository->findOneBy(['username' => $name]) !== null; ++$number) {
            $name = sprintf('%s %d', self::API_USER_NAME, $number);
        }

        return $name;
    }

    /**
     * @return array<int, TeamEntity> team id => team, for the ids that exist
     */
    private function teamsById(ReportData $report): array
    {
        $ids = [];
        foreach ($report->teams as $side) {
            if ($side->teamId !== null) {
                $ids[] = $side->teamId;
            }
        }
        if ($ids === []) {
            return [];
        }

        $teams = [];
        foreach ($this->teamRepository->findBy(['id' => $ids]) as $team) {
            $teams[(int) $team->id] = $team;
        }

        return $teams;
    }

    /**
     * @return array<string, UserEntity> BZID => user, for the players the website knows
     */
    private function usersByBzid(ReportData $report): array
    {
        $bzids = [];
        foreach ($report->teams as $side) {
            foreach ($side->players as $player) {
                $bzids[$player->bzid] = $player->bzid;
            }
        }
        if ($bzids === []) {
            return [];
        }

        $users = [];
        foreach ($this->userRepository->findBy(['bzbbId' => array_values($bzids)]) as $user) {
            $users[(string) $user->bzbbId] = $user;
        }

        return $users;
    }
}
