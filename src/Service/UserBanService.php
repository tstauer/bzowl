<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\UserBanEntity;
use App\Entity\UserEntity;
use App\Enum\BanLengthEnum;
use App\Event\UserBannedEvent;
use App\Repository\UserBanRepository;
use DateTimeImmutable;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Bans from league matches (docs/domain/users.md "Bans"). A player has at
 * most one running ban: the player's row is locked while it is checked, so
 * two admins at once still make one ban.
 */
final readonly class UserBanService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserBanRepository $banRepository,
        private EventDispatcherInterface $eventDispatcher,
        private ClockInterface $clock,
    ) {
    }

    public function runningBan(UserEntity $player): ?UserBanEntity
    {
        return $this->banRepository->findRunningByUsers([$player], $this->clock->now())[(int) $player->id] ?? null;
    }

    /**
     * @return UserBanEntity|null the new ban, or null when one was running already
     */
    public function ban(
        UserEntity $admin,
        UserEntity $player,
        string $reason,
        BanLengthEnum $length,
        ?DateTimeImmutable $lastDay,
    ): ?UserBanEntity {
        $now = $this->clock->now();

        $ban = $this->entityManager->wrapInTransaction(function () use ($admin, $player, $reason, $length, $lastDay, $now): ?UserBanEntity {
            $this->entityManager->lock($player, LockMode::PESSIMISTIC_WRITE);
            if ($this->runningBan($player) !== null) {
                return null;
            }

            $ban = new UserBanEntity($player, trim($reason), $admin, $now, $length->endsAt($now, $lastDay));
            $this->entityManager->persist($ban);

            return $ban;
        });

        if ($ban !== null) {
            $this->eventDispatcher->dispatch(new UserBannedEvent($ban));
        }

        return $ban;
    }

    /**
     * Lifts the running ban early. Without one there is nothing to do: a
     * second lift, or one after the ban ran out, counts as done.
     */
    public function lift(UserEntity $admin, UserEntity $player): void
    {
        $this->entityManager->wrapInTransaction(function () use ($admin, $player): void {
            $this->entityManager->lock($player, LockMode::PESSIMISTIC_WRITE);
            $this->runningBan($player)?->lift($admin, $this->clock->now());
        });
    }
}
