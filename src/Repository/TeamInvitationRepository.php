<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\TeamEntity;
use App\Entity\TeamInvitationEntity;
use App\Entity\UserEntity;
use App\Enum\InvitationStatusEnum;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<TeamInvitationEntity>
 */
class TeamInvitationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TeamInvitationEntity::class);
    }

    /**
     * Find pending invitations for a user
     *
     * @return TeamInvitationEntity[]
     */
    public function findPendingInvitationsForUser(UserEntity $user): array
    {
        return $this->createQueryBuilder('i')
            ->where('i.invitedUser = :user')
            ->andWhere('i.status = :status')
            ->andWhere('i.expiresAt > :now')
            ->setParameter('user', $user)
            ->setParameter('status', InvitationStatusEnum::PENDING)
            ->setParameter('now', new DateTimeImmutable(), Types::DATETIME_UTC_IMMUTABLE)
            ->orderBy('i.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Find pending invitations sent by a team
     *
     * @return TeamInvitationEntity[]
     */
    public function findPendingInvitationsForTeam(TeamEntity $team): array
    {
        return $this->createQueryBuilder('i')
            ->where('i.team = :team')
            ->andWhere('i.status = :status')
            ->andWhere('i.expiresAt > :now')
            ->setParameter('team', $team)
            ->setParameter('status', InvitationStatusEnum::PENDING)
            ->setParameter('now', new DateTimeImmutable(), Types::DATETIME_UTC_IMMUTABLE)
            ->orderBy('i.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Check if a pending invitation exists between team and user
     */
    public function hasPendingInvitation(TeamEntity $team, UserEntity $user): bool
    {
        return $this->createQueryBuilder('i')
            ->select('COUNT(i.id)')
            ->where('i.team = :team')
            ->andWhere('i.invitedUser = :user')
            ->andWhere('i.status = :status')
            ->andWhere('i.expiresAt > :now')
            ->setParameter('team', $team)
            ->setParameter('user', $user)
            ->setParameter('status', InvitationStatusEnum::PENDING)
            ->setParameter('now', new DateTimeImmutable(), Types::DATETIME_UTC_IMMUTABLE)
            ->getQuery()
            ->getSingleScalarResult() > 0;
    }

    /**
     * Find invitation by token
     */
    public function findOneByToken(string $token): ?TeamInvitationEntity
    {
        return $this->findOneBy(['token' => $token]);
    }

    /**
     * Deletes every open invitation of a team, expired ones included, when the
     * team is deactivated. Deleting rather than revoking keeps the unique key
     * on (team, player, status) out of the way of an older revoked invitation.
     *
     * @return int how many invitations were deleted
     */
    public function deletePendingInvitationsForTeam(TeamEntity $team): int
    {
        return $this->createQueryBuilder('i')
            ->delete()
            ->where('i.team = :team')
            ->andWhere('i.status = :status')
            ->setParameter('team', $team)
            ->setParameter('status', InvitationStatusEnum::PENDING)
            ->getQuery()
            ->execute();
    }

    /**
     * Delete expired invitations
     */
    public function deleteExpiredInvitations(): int
    {
        return $this->createQueryBuilder('i')
            ->delete()
            ->where('i.status = :status')
            ->andWhere('i.expiresAt < :now')
            ->setParameter('status', InvitationStatusEnum::PENDING)
            ->setParameter('now', new DateTimeImmutable(), Types::DATETIME_UTC_IMMUTABLE)
            ->getQuery()
            ->execute();
    }
}
