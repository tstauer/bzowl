<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\ListPageViewData;
use App\Dto\OnlineUserViewData;
use App\Dto\UserViewData;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Entity\UserPresenceEntity;
use App\Integration\BZFlag\Bzbb\BzbbApiService;
use App\Repository\MatchParticipationRepository;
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
        private ListPaginator $listPaginator,
        private MatchParticipationRepository $participationRepository,
        private ActivityScore $activityScore,
        private EloCalculator $eloCalculator,
    ) {

    }

    public function getViewData(
        UserEntity $userEntity,
        bool $includeAdminComments,
        ?float $activity = null,
        ?int $matchesPlayed = null,
        ?DateTimeImmutable $lastSeenAt = null,
        ?int $rating = null,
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
            $userEntity->country,
            $userEntity->timezone,
            $userEntity->description,
            $includeAdminComments ? $userEntity->adminComments: null,
            $userEntity->avatarFilename,
            $userEntity->bzbbId,
            $bzbbProfileUrl,
            $activity,
            $matchesPlayed,
            $lastSeenAt,
            $rating,
        );
    }

    /**
     * The profile: the player's data plus how active they are now and how many
     * matches they played in total.
     */
    public function getProfileViewData(UserEntity $userEntity, bool $includeAdminComments, DateTimeImmutable $now): UserViewData
    {
        $activity = $this->recentActivityByUser([$userEntity->id], $now)[$userEntity->id] ?? 0.0;

        return $this->getViewData($userEntity, $includeAdminComments, $activity, $this->participationRepository->countParticipations($userEntity->id));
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
     * @return ListPageViewData<UserViewData>|null
     */
    public function getListPage(int $page): ?ListPageViewData
    {
        $listPage = $this->listPaginator
            ->paginate($this->repository->createActiveListQueryBuilder(), $page, self::LIST_PAGE_SIZE);
        if ($listPage === null) {
            return null;
        }

        // One query for the whole page instead of one per player.
        $activity = $this->recentActivityByUser(
            array_map(static fn(UserEntity $user): int => $user->id, $listPage->items),
            new DateTimeImmutable(),
        );

        $ids = array_map(static fn(UserEntity $user): int => $user->id, $listPage->items);
        $seen = $this->presenceRepository->lastSeenByUser($ids);
        $ratings = $this->participationRepository->findLatestRatingsForUsers($ids);

        return $listPage->map(function (UserEntity $user) use ($activity, $seen, $ratings): UserViewData {
            // A login is a visit too; the heartbeat only runs while a tab is open.
            $times = array_filter([$seen[$user->id] ?? null, $user->lastLoginAt]);

            return $this->getViewData(
                $user,
                false,
                $activity[$user->id] ?? 0.0,
                lastSeenAt: $times === [] ? null : max($times),
                rating: $ratings[$user->id] ?? $this->eloCalculator->getDefaultRating(),
            );
        });
    }

    /**
     * @param list<int> $userIds
     * @return array<int, float> user id => activity of the recent window; players without matches are absent
     */
    private function recentActivityByUser(array $userIds, DateTimeImmutable $now): array
    {
        if ($userIds === []) {
            return [];
        }

        $durations = [];
        foreach ($this->participationRepository->findActivityRowsBetween($this->activityScore->recentSince($now), $now, $userIds) as $row) {
            $durations[$row['userId']][] = $row['duration'];
        }

        return array_map(fn(array $userDurations): float => $this->activityScore->totalFor($userDurations), $durations);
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
