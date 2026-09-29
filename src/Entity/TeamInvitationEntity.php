<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\InvitationStatusEnum;
use App\Repository\TeamInvitationRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: TeamInvitationRepository::class)]
#[ORM\Table(name: 'bzowl_team_invitation')]
#[ORM\UniqueConstraint(name: 'unique_team_user_invitation', columns: ['team_id', 'invited_user_id', 'status'])]
class TeamInvitationEntity
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\ManyToOne(targetEntity: TeamEntity::class)]
    #[ORM\JoinColumn(name: 'team_id', nullable: false, onDelete: 'CASCADE')]
    public TeamEntity $team;

    #[ORM\ManyToOne(targetEntity: UserEntity::class)]
    #[ORM\JoinColumn(name: 'invited_user_id', nullable: false, onDelete: 'CASCADE')]
    public UserEntity $invitedUser;

    #[ORM\ManyToOne(targetEntity: UserEntity::class)]
    #[ORM\JoinColumn(name: 'inviter_id', nullable: false, onDelete: 'CASCADE')]
    public UserEntity $inviter;

    #[ORM\Column(type: Types::STRING, length: 64, unique: true)]
    public string $token;

    #[ORM\Column(type: Types::STRING, enumType: InvitationStatusEnum::class)]
    public InvitationStatusEnum $status = InvitationStatusEnum::PENDING;

    #[ORM\Column(type: Types::DATETIME_UTC_IMMUTABLE)]
    public DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_UTC_IMMUTABLE)]
    public DateTimeImmutable $expiresAt;

    #[ORM\Column(type: Types::DATETIME_UTC_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $respondedAt = null;

    public function __construct()
    {
        $this->createdAt = new DateTimeImmutable();
        $this->expiresAt = new DateTimeImmutable('+7 days');
        $this->token = bin2hex(random_bytes(32));
    }

    public function isExpired(): bool
    {
        return $this->expiresAt < new DateTimeImmutable();
    }

    public function isPending(): bool
    {
        return $this->status === InvitationStatusEnum::PENDING && !$this->isExpired();
    }
}
