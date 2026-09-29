<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\MatchTypeEnum;
use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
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

    #[ORM\Column(type: Types::DATETIME_UTC_IMMUTABLE)]
    public DateTimeImmutable $timestamp;

    #[ORM\Column(type: Types::DATEINTERVAL)]
    public DateInterval $duration;

    // Official by default: legacy rows predate the column and were all rated.
    #[ORM\Column(length: 10, enumType: MatchTypeEnum::class, options: ['default' => 'official'])]
    public MatchTypeEnum $type = MatchTypeEnum::OFFICIAL;

    /** @var Collection<int, MatchResultEntity> */
    #[ORM\OneToMany(targetEntity: MatchResultEntity::class, mappedBy: 'match', cascade: ['persist', 'remove'], orphanRemoval: true)]
    public Collection $results;

    // Many matches point at the same editor; a unique constraint here would break the
    // second edit by the same user. Deliberately unidirectional: UserEntity must not
    // grow a lazy-loaded collection of every match someone ever touched.
    #[ORM\ManyToOne(targetEntity: UserEntity::class)]
    #[ORM\JoinColumn(name: 'last_modified_by', referencedColumnName: 'id')]
    private ?UserEntity $lastModifiedBy = null;

    // Nullable: legacy matches only know who entered them (userid import), never when.
    #[ORM\Column(type: Types::DATETIME_UTC_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $lastModifiedAt = null;

    public function __construct()
    {
        // In UTC like every stored date: the match form is pinned to UTC and refuses
        // a default in the server's own zone.
        $this->timestamp = new DateTimeImmutable('now', new DateTimeZone('UTC'));

        // default is 30 minutes
        $this->duration = new DateInterval('PT30M');

        $this->results = new ArrayCollection();
    }

    public function getLastModifiedBy(): ?UserEntity
    {
        return $this->lastModifiedBy;
    }

    public function setLastModifiedBy(?UserEntity $user): self
    {
        $this->lastModifiedBy = $user;

        return $this;
    }

    public function getLastModifiedAt(): ?DateTimeImmutable
    {
        return $this->lastModifiedAt;
    }

    public function setLastModifiedAt(?DateTimeImmutable $lastModifiedAt): self
    {
        $this->lastModifiedAt = $lastModifiedAt;

        return $this;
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
