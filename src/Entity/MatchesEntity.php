<?php

namespace App\Entity;

use DateInterval;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity()]
#[ORM\Table(name: 'bzowl_match')]
class MatchesEntity
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    public DateTimeImmutable $timestamp;

    #[ORM\Column(type: Types::DATEINTERVAL)]
    public DateInterval $duration;

    #[ORM\OneToMany(targetEntity: MatchResultEntity::class, mappedBy: 'match')]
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
}
