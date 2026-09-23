<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\MatchParticipationRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * One user's participation in a match on one team's side.
 *
 * Carries the player's individual ELO rating before/after the match — the
 * player-level counterpart to MatchResultEntity's team ratings, derived from
 * the same replay chain (see MatchRatingService). Null ratings mean unrated
 * (fun match or a side without a recorded opponent baseline), never a magic 0.
 */
#[ORM\Entity(repositoryClass: MatchParticipationRepository::class)]
#[ORM\Table(name: 'bzowl_match_participation')]
#[ORM\UniqueConstraint(name: 'uniq_match_participation', columns: ['match_result_id', 'user_id'])]
class MatchParticipationEntity
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'participations')]
    #[ORM\JoinColumn(nullable: false)]
    public ?MatchResultEntity $matchResult = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public ?UserEntity $user = null;

    #[ORM\Column(nullable: true)]
    public ?int $oldRating = null;

    #[ORM\Column(nullable: true)]
    public ?int $newRating = null;
}
