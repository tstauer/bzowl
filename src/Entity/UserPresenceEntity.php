<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\UserPresenceRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * When a logged-in player's browser last reported an open, visible tab
 * (presence heartbeat, assets/controllers/presence_controller.js). Kept out of
 * bzowl_user on purpose: heartbeats write every minute per player, the user
 * row is read on every request for the session.
 */
#[ORM\Entity(repositoryClass: UserPresenceRepository::class)]
#[ORM\Table(name: 'bzowl_user_presence')]
#[ORM\Index(name: 'idx_last_seen_at', columns: ['last_seen_at'])]
class UserPresenceEntity
{
    public function __construct(
        #[ORM\Id]
        #[ORM\OneToOne(targetEntity: UserEntity::class)]
        #[ORM\JoinColumn(name: 'user_id', nullable: false, onDelete: 'CASCADE')]
        public UserEntity $user,

        #[ORM\Column(type: Types::DATETIME_UTC_IMMUTABLE)]
        public DateTimeImmutable $lastSeenAt,
    ) {
    }
}
