<?php

declare(strict_types=1);

namespace App\Service\Import;

use App\Entity\MatchEntity;
use App\Entity\MatchResultEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Enum\MatchTypeEnum;
use App\Service\MapName;
use DateInterval;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * The matches with their two sides and players, after the players and teams.
 * No rating comes over: the importer works them out by our own rules.
 */
final readonly class MatchImport
{
    /** So many at once, then the memory is emptied. */
    private const int BATCH = 500;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        private TechnicalAccount $technicalAccount,
    ) {
    }

    /**
     * @param iterable<OldMatch> $matches
     *
     * @return int how many
     */
    public function import(iterable $matches, ImportReport $report): int
    {
        $technicalAccount = null;
        $taken = 0;
        foreach ($matches as $old) {
            $playedAt = $old->playedAt ?? $this->clock->now();
            $label = sprintf('Match %d of %s', $old->id, $playedAt->format('Y-m-d H:i'));
            $type = $old->type;
            [$first, $second] = $old->sides;
            if ($type === MatchTypeEnum::OFFICIAL && $first->team === null && $second->team === null) {
                // It would have nothing to count for (docs/intent/match-api.md).
                $report->note('Official matches without a league team, taken over as fun matches', $label);
                $type = MatchTypeEnum::FUN;
            }
            if ($first->equals($second)) {
                $report->note('Matches with the same color or team on both sides', $label);
                // A team cannot win points from itself.
                $type = MatchTypeEnum::FUN;
            }

            $match = new MatchEntity(
                $this->entityManager->getReference(UserEntity::class, $old->enteredBy ?? $technicalAccount ??= $this->technicalAccount->id()),
                $old->enteredAt ?? $playedAt,
            );
            $match->id = $old->id;
            $match->timestamp = $playedAt;
            $match->duration = self::minutes($old->minutes);
            $match->type = $type;
            $match->map = MapName::clean($old->map);
            foreach ($old->sides as $side) {
                $result = new MatchResultEntity();
                $result->team = $side->team === null ? null : $this->entityManager->getReference(TeamEntity::class, $side->team);
                $result->teamColor = $side->color;
                $result->score = $side->score;
                foreach ($side->players as $player) {
                    $result->addParticipant($this->entityManager->getReference(UserEntity::class, $player));
                }
                $match->addResult($result);
            }
            $this->entityManager->persist($match);

            if (++$taken % self::BATCH === 0) {
                $this->entityManager->flush();
                $this->entityManager->clear();
            }
        }
        $this->entityManager->flush();
        $this->entityManager->clear();

        return $taken;
    }

    /** As hours and minutes: the match page shows both. */
    private static function minutes(int $minutes): DateInterval
    {
        return new DateTimeImmutable('@0')->diff(new DateTimeImmutable('@' . 60 * $minutes));
    }
}
