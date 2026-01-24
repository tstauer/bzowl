<?php

namespace App\Service;

use App\Dto\UserViewData;
use App\Entity\UserEntity;
use App\Repository\UserRepository;

final readonly class UserService
{
    public function __construct(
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
}
