<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\MatchResultRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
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
    public ?MatchEntity $match = null;

    #[ORM\ManyToOne(inversedBy: 'matchHistory')]
    #[ORM\JoinColumn(nullable: false)]
    public ?TeamEntity $team = null;

    #[ORM\Column]
    public int $score = 0;

    #[ORM\Column(length: 20, nullable: true)]
    public ?string $teamColor = null;

    // Nullable: unrated matches (type fun) carry no ratings, and null is more
    // honest than a magic 0 that would poison the derived team score.
    #[ORM\Column(nullable: true)]
    public ?int $oldRating = null;

    #[ORM\Column(nullable: true)]
    public ?int $newRating = null;

    /** @var Collection<int, UserEntity> */
    #[ORM\ManyToMany(targetEntity: UserEntity::class)]
    #[ORM\JoinTable(name: 'bzowl_match_result_participant')]
    public Collection $participants;

    public function __construct()
    {
        $this->participants = new ArrayCollection();
    }

    public function addParticipant(UserEntity $participant): self
    {
        if (!$this->participants->contains($participant)) {
            $this->participants->add($participant);
        }

        return $this;
    }

    public function removeParticipant(UserEntity $participant): self
    {
        $this->participants->removeElement($participant);

        return $this;
    }
}
