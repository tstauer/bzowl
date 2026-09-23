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

    /**
     * Who played for this team side, with each player's individual rating
     * before/after the match. The participations are the single source of
     * truth; getParticipants() is the derived convenience view of just the users.
     *
     * @var Collection<int, MatchParticipationEntity>
     */
    #[ORM\OneToMany(targetEntity: MatchParticipationEntity::class, mappedBy: 'matchResult', cascade: ['persist', 'remove'], orphanRemoval: true)]
    public Collection $participations;

    public function __construct()
    {
        $this->participations = new ArrayCollection();
    }

    /**
     * @return list<UserEntity>
     */
    public function getParticipants(): array
    {
        $participants = [];
        foreach ($this->participations as $participation) {
            if ($participation->user !== null) {
                $participants[] = $participation->user;
            }
        }

        return $participants;
    }

    public function addParticipant(UserEntity $participant): self
    {
        if (in_array($participant, $this->getParticipants(), true)) {
            return $this;
        }

        $participation = new MatchParticipationEntity();
        $participation->user = $participant;

        return $this->addParticipation($participation);
    }

    public function removeParticipant(UserEntity $participant): self
    {
        foreach ($this->participations->toArray() as $participation) {
            if ($participation->user === $participant) {
                $this->removeParticipation($participation);
            }
        }

        return $this;
    }

    public function addParticipation(MatchParticipationEntity $participation): self
    {
        if (!$this->participations->contains($participation)) {
            $this->participations->add($participation);
            $participation->matchResult = $this;
        }

        return $this;
    }

    public function removeParticipation(MatchParticipationEntity $participation): self
    {
        // Deliberately no matchResult = null on the removed row: orphanRemoval
        // schedules the entity for deletion, and the audit listener still needs
        // the back-reference to stamp the parent match.
        $this->participations->removeElement($participation);

        return $this;
    }
}
