<?php

namespace App\Service;

use App\Dto\UserViewData;
use App\Entity\UserEntity;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

final readonly class UserService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private LoggerInterface $logger,
        public UserRepository $repository,
    ) {

    }

    public function getViewData(UserEntity $userEntity): UserViewData
    {
        return new UserViewData(
            $userEntity->id,
            $userEntity->username,
            $userEntity->team?->name,
            $userEntity->team?->id,
            $userEntity->createdAt,
            $userEntity->lastLoginAt
        );
    }

    public function getListViewData(): array
    {
        $users = $this->repository->findAllActive();

        return array_map(
            fn(UserEntity $user) => $this->getViewData($user),
            $users
        );
    }

    public function updateUser(UserEntity $editorUser, UserEntity $editedUser): void
    {
        $this->entityManager->persist($editedUser);
        $this->entityManager->flush();

        $this->logger->notice('User {username} edited by {editorUsername}', [
            'username' => $editedUser->username,
            'editorUsername' => $editorUser->username,
        ]);
    }
}
