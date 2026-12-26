<?php

declare(strict_types=1);

namespace App\Service\Import;

use App\Entity\UserEntity;
use App\Enum\UserStatusEnum;
use App\Repository\UserRepository;
use App\Service\MatchReportService;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Who entered a match when the old website does not say: the account that
 * enters the matches of the game servers here. Later reports use it, too.
 */
final readonly class TechnicalAccount
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserRepository $userRepository,
    ) {
    }

    /** @return int its number; the players have to be in the database already */
    public function id(): int
    {
        $known = $this->userRepository->findOneBy(['bzbbId' => MatchReportService::API_USER_BZID]);
        if ($known !== null) {
            return (int) $known->id;
        }

        $account = new UserEntity();
        // The accounts of an import bring their numbers, so this one takes the next.
        $account->id = 1 + (int) $this->entityManager->createQuery(sprintf('SELECT MAX(u.id) FROM %s u', UserEntity::class))->getSingleScalarResult();
        $account->bzbbId = MatchReportService::API_USER_BZID;
        $account->username = MatchReportService::API_USER_NAME;
        if ($this->userRepository->findOneBy(['username' => $account->username]) !== null) {
            $account->username .= '_' . $account->id;
        }
        $account->status = UserStatusEnum::LOGIN_DISABLED;
        $this->entityManager->persist($account);
        $this->entityManager->flush();

        return $account->id;
    }
}
