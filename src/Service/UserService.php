<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\ListPageViewData;
use App\Dto\PaginationViewData;
use App\Dto\PlayerSearch;
use App\Dto\UserViewData;
use App\Entity\UserEntity;
use App\Entity\UserPresenceEntity;
use App\Enum\PlayerSortEnum;
use App\Enum\UserStatusEnum;
use App\Integration\BZFlag\Bzbb\BzbbApiService;
use App\Repository\MatchParticipationRepository;
use App\Repository\UserPresenceRepository;
use App\Repository\UserRepository;
use Collator;
use DateInterval;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Locale;
use LogicException;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Intl\Countries;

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

        return $this->getViewData(
            $userEntity,
            $includeAdminComments,
            $activity,
            $this->participationRepository->countParticipations($userEntity->id),
            $this->presenceRepository->lastSeen([$userEntity])[$userEntity->id] ?? null,
        );
    }

    /**
     * Players whose browser reported a visible tab within the online window,
     * most recent first ("Online now" on the player list).
     *
     * @return list<UserViewData>
     */
    public function getOnlineViewData(DateTimeImmutable $now): array
    {
        $since = $now->sub(new DateInterval($this->onlineWindow));

        return array_map(
            fn(UserPresenceEntity $presence): UserViewData => $this->getViewData($presence->user, false),
            $this->presenceRepository->findOnline($since),
        );
    }

    /** Players per page on the player list — the full list reached ~40,000px on phones. */
    public const int LIST_PAGE_SIZE = 50;

    /**
     * One page of the active players the search finds, in the given order, or
     * null when the page does not exist (the controller answers 404).
     *
     * PHP searches and sorts, not the database: it knows ø and ł as o and l in
     * every database, Rating, Activity, and Last seen are worked out here, and
     * one way serves every column. With 273 players that takes
     * about 25 ms in all.
     *
     * @return ListPageViewData<UserViewData>|null
     */
    public function getListPage(int $page, PlayerSortEnum $sort, PlayerSearch $search = new PlayerSearch()): ?ListPageViewData
    {
        $users = $this->repository->findActiveWithTeam();
        if ($search->isActive()) {
            $users = array_values(array_filter($users, $search->matches(...)));
        }
        $pagination = new PaginationViewData($page, self::LIST_PAGE_SIZE, count($users));
        if ($pagination->isOutOfRange()) {
            return null;
        }

        $ids = array_map(static fn(UserEntity $user): int => $user->id, $users);
        $activity = $this->recentActivityByUser($ids, new DateTimeImmutable());
        $seen = $this->presenceRepository->lastSeen($users);
        $ratings = $this->participationRepository->findLatestRatingsForUsers($ids);

        $players = array_map(fn(UserEntity $user): UserViewData => $this->getViewData(
            $user,
            false,
            $activity[$user->id] ?? 0.0,
            lastSeenAt: $seen[$user->id] ?? null,
            rating: $ratings[$user->id] ?? $this->eloCalculator->getDefaultRating(),
        ), $users);

        return new ListPageViewData(
            array_slice($this->sorted($players, $sort), $pagination->offset(), self::LIST_PAGE_SIZE),
            $pagination,
        );
    }

    /**
     * Without a value (no country, never seen) stands at the end in both
     * directions; equal values go by callsign.
     *
     * @param list<UserViewData> $players
     * @return list<UserViewData>
     */
    private function sorted(array $players, PlayerSortEnum $sort): array
    {
        $value = match ($sort->column()) {
            'callsign' => static fn(UserViewData $player): string => $player->username,
            // "" for no team: from A to Z, the players a captain can invite come first.
            'team' => static fn(UserViewData $player): string => $player->teamName ?? '',
            'country' => static fn(UserViewData $player): ?string => $player->country === null || !Countries::exists($player->country)
                ? $player->country
                : Countries::getName($player->country),
            'rating' => static fn(UserViewData $player): ?int => $player->rating,
            'activity' => static fn(UserViewData $player): ?float => $player->activity,
            'joined' => static fn(UserViewData $player): DateTimeImmutable => $player->createdAt,
            'seen' => static fn(UserViewData $player): ?DateTimeImmutable => $player->lastSeenAt,
            default => throw new LogicException(sprintf('The player list has no column "%s".', $sort->column())),
        };
        // As people read names: case and accents hardly count, "player2" before "player10".
        $names = new Collator(Locale::getDefault());
        $names->setAttribute(Collator::NUMERIC_COLLATION, Collator::ON);
        $direction = $sort->isDescending() ? -1 : 1;

        usort($players, static function (UserViewData $a, UserViewData $b) use ($value, $names, $direction): int {
            [$left, $right] = [$value($a), $value($b)];
            $order = match (true) {
                $left === null || $right === null => ($left === null) <=> ($right === null),
                is_string($left) => $direction * (int) $names->compare($left, $right),
                default => $direction * ($left <=> $right),
            };

            return $order ?: (int) $names->compare($a->username, $b->username) ?: $a->id <=> $b->id;
        });

        return $players;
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

    /**
     * Keeps the row: matches, ratings, and messages of others point to it.
     */
    public function deleteUser(UserEntity $editorUser, UserEntity $userEntity): void
    {
        if ($userEntity->isCaptainOfActiveTeam()) {
            throw new LogicException('The captain of an active team cannot be deleted.');
        }

        // Off the member list first, as in TeamService::leaveTeam().
        $userEntity->team?->members->removeElement($userEntity);
        $userEntity->team = null;
        $userEntity->status = UserStatusEnum::DELETED;
        $this->entityManager->flush();

        $this->logger->notice('User {username} deleted by {editorUsername}', [
            'username' => $userEntity->username,
            'editorUsername' => $editorUser->username,
        ]);
    }
}
