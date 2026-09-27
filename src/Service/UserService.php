<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\OnlineUserViewData;
use App\Dto\PaginationViewData;
use App\Dto\UserViewData;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Entity\UserPresenceEntity;
use App\Integration\BZFlag\Bzbb\BzbbApiService;
use App\Repository\UserPresenceRepository;
use App\Repository\UserRepository;
use DateInterval;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class UserService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private LoggerInterface $logger,
        public UserRepository $repository,
        private BzbbApiService $bzbbApiService,
        private UserPresenceRepository $presenceRepository,
        #[Autowire('%presence.online_window%')]
        private string $onlineWindow,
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

    /**
     * Players whose browser reported a visible tab within the online window,
     * most recent first ("Online now" on the player list).
     *
     * @return list<OnlineUserViewData>
     */
    public function getOnlineViewData(DateTimeImmutable $now): array
    {
        $since = $now->sub(new DateInterval($this->onlineWindow));

        return array_map(
            fn(UserPresenceEntity $presence) => new OnlineUserViewData(
                $this->getViewData($presence->user, false),
                $presence->lastSeenAt,
                max(0, intdiv($now->getTimestamp() - $presence->lastSeenAt->getTimestamp(), 60)),
            ),
            $this->presenceRepository->findOnline($since),
        );
    }

    /** Players per page on the player list — the full list reached ~40,000px on phones. */
    public const int LIST_PAGE_SIZE = 50;

    /**
     * One page of the active players, or null when the page does not exist
     * (the controller answers 404).
     *
     * @return array{users: list<UserViewData>, pagination: PaginationViewData}|null
     */
    public function getListPage(int $page): ?array
    {
        $pagination = new PaginationViewData($page, self::LIST_PAGE_SIZE, $this->repository->countActive());
        if ($pagination->isOutOfRange()) {
            return null;
        }

        return [
            'users' => array_map(
                fn(UserEntity $user) => $this->getViewData($user, false),
                $this->repository->findActivePage($pagination->perPage, $pagination->offset()),
            ),
            'pagination' => $pagination,
        ];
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
