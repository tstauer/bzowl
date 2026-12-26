<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\TeamRepository;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: TeamRepository::class)]
#[ORM\Table(name: 'bzowl_team')]
class TeamEntity
{
    /** The team forms check the same length (TeamNameType). */
    public const int NAME_MAX_LENGTH = 50;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column(type: Types::STRING, length: self::NAME_MAX_LENGTH, unique: true)]
    // Empty, so a new team's form starts empty; the old default is its placeholder (TeamNameType).
    public string $name = '';

    #[ORM\OneToOne(targetEntity: UserEntity::class)]
    #[ORM\JoinColumn(name: 'owner_id', referencedColumnName: 'id', nullable: true)]
    public ?UserEntity $owner = null;

    /** @var Collection<int, UserEntity> */
    #[ORM\OneToMany(targetEntity: UserEntity::class, mappedBy: 'team')]
    public Collection $members;

    /** @var Collection<int, MatchResultEntity> */
    #[ORM\OneToMany(targetEntity: MatchResultEntity::class, mappedBy: 'team')]
    public Collection $matchHistory;

    #[ORM\Column(length: 255, nullable: true)]
    public ?string $logoUrl = null;

    #[ORM\Column(length: 255, nullable: true)]
    public ?string $avatarFilename = null;

    #[ORM\Column(type: Types::TEXT, options: ['default' => ''])]
    public string $description = '';

    #[ORM\Column(length: 5000)]
    public string $rawDescription = '';

    #[ORM\Column()]
    public bool $isPubliclyJoinable = true;

    #[ORM\Column(type: Types::DATETIME_UTC_IMMUTABLE)]
    public ?DateTimeImmutable $created = null;

    #[ORM\Column()]
    // Teams with match history are deactivated (not hard-deleted).
    // One of the three team states, see TeamStatusEnum.
    public bool $isDeactivated = false;

    /*
     * What the page of a deactivated team tells: when, by whom (and whether
     * they were its captain then), and how many members deactivating removed.
     * Empty for teams deactivated before 2026-12-10 and for active teams.
     */
    #[ORM\Column(type: Types::DATETIME_UTC_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $deactivatedAt = null;

    #[ORM\ManyToOne(targetEntity: UserEntity::class)]
    #[ORM\JoinColumn(name: 'deactivated_by_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    public ?UserEntity $deactivatedBy = null;

    #[ORM\Column(options: ['default' => false])]
    public bool $deactivatedByCaptain = false;

    #[ORM\Column(nullable: true)]
    public ?int $deactivatedMemberCount = null;

    public function __construct(?UserEntity $owner = null)
    {
        $this->owner = $owner;
        $this->members = new ArrayCollection();
        $this->matchHistory = new ArrayCollection();
        $this->created = new DateTimeImmutable();
    }
}
