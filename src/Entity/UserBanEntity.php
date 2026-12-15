<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\UserBanRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A player banned from league matches (docs/domain/users.md "Bans"). The
 * ban keeps them out of the line-up of a league match; they can still log in.
 *
 * Every ban stays as history. Whether it runs is worked out from its end and
 * its lifting, so nothing has to switch it off when it ends.
 */
#[ORM\Entity(repositoryClass: UserBanRepository::class)]
#[ORM\Table(name: 'bzowl_user_ban')]
class UserBanEntity
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\ManyToOne(targetEntity: UserEntity::class)]
    #[ORM\JoinColumn(nullable: false)]
    public UserEntity $user;

    /** Public: the player, everyone in a refused line-up, and the list of bans show it. */
    #[ORM\Column(type: Types::TEXT)]
    public string $reason;

    /** Empty for bans taken over from the old website, which kept no date. */
    #[ORM\Column(type: Types::DATETIME_UTC_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $createdAt;

    #[ORM\ManyToOne(targetEntity: UserEntity::class)]
    #[ORM\JoinColumn(nullable: true)]
    public ?UserEntity $createdBy;

    /**
     * The first moment the ban no longer runs, e.g. 26 Oct 00:00 UTC for a
     * ban whose last day is 25 Oct. Empty for a ban without an end.
     */
    #[ORM\Column(type: Types::DATETIME_UTC_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $endsAt;

    #[ORM\Column(type: Types::DATETIME_UTC_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $liftedAt = null;

    #[ORM\ManyToOne(targetEntity: UserEntity::class)]
    #[ORM\JoinColumn(nullable: true)]
    public ?UserEntity $liftedBy = null;

    public function __construct(
        UserEntity $user,
        string $reason,
        ?UserEntity $createdBy,
        ?DateTimeImmutable $createdAt,
        ?DateTimeImmutable $endsAt,
    ) {
        $this->user = $user;
        $this->reason = $reason;
        $this->createdBy = $createdBy;
        $this->createdAt = $createdAt;
        $this->endsAt = $endsAt;
    }

    public function isRunning(DateTimeImmutable $now): bool
    {
        return $this->liftedAt === null && ($this->endsAt === null || $this->endsAt > $now);
    }

    public function lift(UserEntity $admin, DateTimeImmutable $now): void
    {
        $this->liftedAt = $now;
        $this->liftedBy = $admin;
    }

    public function wasLiftedEarly(): bool
    {
        return $this->liftedAt !== null;
    }

    /**
     * When the ban stopped, or will stop: lifted, or else its end. Null for a
     * ban without an end that was never lifted. The list of bans keeps a ban
     * until 12 months after this.
     */
    public function endedAt(): ?DateTimeImmutable
    {
        return $this->liftedAt ?? $this->endsAt;
    }
}
