<?php

declare(strict_types=1);

namespace App\Service\Import;

use App\Entity\UserEntity;
use App\Enum\UserStatusEnum;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

final readonly class PlayerImport
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param iterable<OldPlayer> $players the first of two with one name keeps it
     *
     * @return int how many
     */
    public function import(iterable $players, ImportReport $report): int
    {
        $names = new UniqueNames(UserEntity::USERNAME_MAX_LENGTH);
        $forumNumbers = [];
        $taken = 0;
        foreach ($players as $old) {
            $forumNumber = $old->forumNumber;
            if ($forumNumber !== '' && isset($forumNumbers[$forumNumber])) {
                $report->note('Players with the forum number of another one: only the first can log in', $old->name);
                $forumNumber = '';
            }
            $forumNumbers[$forumNumber] = true;

            // Without a forum number nobody can log in, so the name stays free for whoever can;
            // "Deleted player 12" has its number already.
            $name = $names->take($old->name, $old->id, $forumNumber !== '' || str_ends_with($old->name, ' ' . $old->id));
            if ($name !== $old->name) {
                $report->note('Players with another name', $old->name . ' → ' . $name);
            }

            $player = new UserEntity();
            $player->id = $old->id;
            $player->bzbbId = $forumNumber === '' ? null : $forumNumber;
            $player->username = $name;
            $player->status = $old->status;
            $player->createdAt = $old->createdAt ?? $this->clock->now();
            $player->lastLoginAt = $old->lastLoginAt;
            $player->country = $old->country;
            $player->timezone = $old->timezone;
            $player->adminComments = $old->adminComments;
            if ($old->status === UserStatusEnum::ACTIVE) {
                $player->description = $old->description;
            }
            $this->entityManager->persist($player);
            ++$taken;
        }
        $this->entityManager->flush();
        $this->entityManager->clear();

        return $taken;
    }
}
