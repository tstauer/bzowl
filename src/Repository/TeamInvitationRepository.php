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
use Doctrine\ORM\Query;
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
     * The invitations a player can still answer, newest first, with team and
     * inviter: none of a deactivated team, nobody can answer those.
     *
     * @return TeamInvitationEntity[]
     */
    public function findPendingInvitationsForUser(UserEntity $user): array
    {
        return $this->createQueryBuilder('i')
            ->addSelect('t', 'inviter')
            ->join('i.team', 't')
            ->join('i.inviter', 'inviter')
            ->where('i.invitedUser = :user')
            ->andWhere('t.isDeactivated = false')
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
        // The player's team in the same query: the list names it.
        return $this->createQueryBuilder('i')
            ->addSelect('u', 'ut', 'inviter')
            ->join('i.invitedUser', 'u')
            ->leftJoin('u.team', 'ut')
            ->join('i.inviter', 'inviter')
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
     * The team's open invitation to the player; there is at most one
     * (InviteUserToTeamMessageHandler keeps it that way).
     */
    public function findPendingInvitation(TeamEntity $team, UserEntity $user): ?TeamInvitationEntity
    {
        return $this->createQueryBuilder('i')
            ->where('i.team = :team')
            ->andWhere('i.invitedUser = :user')
            ->andWhere('i.status = :status')
            ->andWhere('i.expiresAt > :now')
            ->setParameter('team', $team)
            ->setParameter('user', $user)
            ->setParameter('status', InvitationStatusEnum::PENDING)
            ->setParameter('now', new DateTimeImmutable(), Types::DATETIME_UTC_IMMUTABLE)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * The team's latest invitation to the player, whatever became of it, so an
     * old link can say why it ended. A team may invite again after a decline,
     * so there can be several; the same moment goes to the last saved.
     */
    public function findLatestInvitation(TeamEntity $team, UserEntity $user): ?TeamInvitationEntity
    {
        return $this->createQueryBuilder('i')
            ->where('i.team = :team')
            ->andWhere('i.invitedUser = :user')
            ->setParameter('team', $team)
            ->setParameter('user', $user)
            ->orderBy('i.createdAt', 'DESC')
            ->addOrderBy('i.id', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Reads the invitation again from the database, for a handler that waited
     * for the team lock while another one may have answered or deleted it.
     * find() and refresh() cannot tell: find() hands back the copy already
     * loaded, and refresh() leaves it as it was when the row is gone.
     */
    public function findFresh(int $id): ?TeamInvitationEntity
    {
        return $this->createQueryBuilder('i')
            ->where('i.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->setHint(Query::HINT_REFRESH, true)
            ->getOneOrNullResult();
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
     * team is deactivated. Nothing shows an invitation once it is no longer
     * open, so deleting it loses nothing.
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
     * Delete expired invitations. Nothing calls it on a schedule: an expired
     * invitation's link still says "expired on …" on the team page, and that
     * reason goes with the row.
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
