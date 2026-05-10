<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\UserViewData;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Integration\BZFlag\Bzbb\BzbbApiService;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

final readonly class UserService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private LoggerInterface $logger,
        public UserRepository $repository,
        private BzbbApiService $bzbbApiService,
    ) {

    }

    public function getViewData(
        UserEntity $userEntity,
        bool $includeAdminComments,
    ): UserViewData {
        $bzbbProfileUrl = $userEntity->bzbbId !== null
            ? $this->bzbbApiService->getProfileUrl($userEntity->bzbbId)
            : null;

        return new UserViewData(
            $userEntity->id,
            $userEntity->username,
            $userEntity->team?->name,
            $userEntity->team?->id,
            $userEntity->createdAt,
            $userEntity->lastLoginAt,
            $userEntity->location,
            $userEntity->timezone,
            $userEntity->description,
            $includeAdminComments ? $userEntity->adminComments: null,
            $userEntity->avatarFilename,
            $userEntity->bzbbId,
            $bzbbProfileUrl,
        );
    }

    public function getListViewData(): array
    {
        $users = $this->repository->findAllActive();

        return array_map(
            fn(UserEntity $user) => $this->getViewData($user, false),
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

    public function deleteUser(UserEntity $editorUser, UserEntity $userEntity): void
    {
        $team = $userEntity->team;
        if ($team instanceof TeamEntity) {
            $userEntity->team->members->removeElement($userEntity);
        }
        $userEntity->team = null;

        $this->entityManager->remove($userEntity);
        $this->entityManager->flush();

        $this->logger->notice('User {username} deleted by {editorUsername}', [
            'username' => $userEntity->username,
            'editorUsername' => $editorUser->username,
        ]);
    }
}
