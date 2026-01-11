<?php

namespace App\Entity;

use App\Repository\MatchResultRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: MatchResultRepository::class)]
#[ORM\Table(name: 'bzowl_match_result')]
class MatchResultEntity
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'results')]
    #[ORM\JoinColumn(nullable: false)]
    public ?MatchesEntity $match = null;

    #[ORM\ManyToOne(inversedBy: 'matchHistory')]
    #[ORM\JoinColumn(nullable: false)]
    public ?TeamEntity $team = null;

    #[ORM\Column]
    public int $score = 0;

    #[ORM\Column(length: 20, nullable: true)]
    public ?string $teamColor = null;
}
