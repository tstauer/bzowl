<?php

declare(strict_types=1);

namespace App\Entity;

use DateInterval;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity()]
#[ORM\Table(name: 'bzowl_match')]
class MatchEntity
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    public DateTimeImmutable $timestamp;

    #[ORM\Column(type: Types::DATEINTERVAL)]
    public DateInterval $duration;

    /** @var Collection<int, MatchResultEntity> */
    #[ORM\OneToMany(targetEntity: MatchResultEntity::class, mappedBy: 'match', cascade: ['persist', 'remove'], orphanRemoval: true)]
    public Collection $results;

    #[ORM\OneToOne(targetEntity: UserEntity::class, inversedBy: 'match')]
    #[ORM\JoinColumn(name: 'last_modified_by', referencedColumnName: 'id')]
    private ?int $lastModifiedBy = null;

    public function __construct()
    {
        $this->timestamp = new DateTimeImmutable();

        // default is 30 minutes
        $this->duration = new DateInterval('PT30M');

        $this->results = new ArrayCollection();
    }

    public function addResult(MatchResultEntity $result): self
    {
        if (!$this->results->contains($result)) {
            $this->results->add($result);
            $result->match = $this;
        }

        return $this;
    }

    public function removeResult(MatchResultEntity $result): self
    {
        if ($this->results->removeElement($result)) {
            if ($result->match === $this) {
                $result->match = null;
            }
        }

        return $this;
    }
}
