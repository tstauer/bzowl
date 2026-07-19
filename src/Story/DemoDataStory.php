<?php

declare(strict_types=1);

namespace App\Story;

use App\Entity\TeamEntity;
use App\Factory\MatchEntityFactory;
use App\Factory\MatchResultEntityFactory;
use App\Factory\MessageEntityFactory;
use App\Factory\NewsEntityFactory;
use App\Factory\TeamEntityFactory;
use App\Factory\UserEntityFactory;
use App\Service\MatchService;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\EntityManagerInterface;
use RuntimeException;
use Zenstruck\Foundry\Story;

final class DemoDataStory extends Story
{
    public function __construct(
        private readonly MatchService $matchService,
        private readonly EntityManagerInterface $entityManager
    ) {
    }

    public function build(): void
    {
        // Require DefaultUsersStory so testuser exists
        DefaultUsersStory::load();

        $testUser = UserEntityFactory::repository()->findOneBy(['username' => 'testuser']);
        if (!$testUser) {
            throw new RuntimeException('testuser not found.');
        }

        $tsUser = UserEntityFactory::repository()->findOneBy(['username' => 'ts']);
        if (!$tsUser) {
            throw new RuntimeException('ts test user not found.');
        }

        // 1. Create 10 random Teams
        // Our customized TeamEntityFactory automatically creates an owner for each team.
        TeamEntityFactory::createMany(10);

        // 2. Create 30 random users
        UserEntityFactory::createMany(30);

        // 3. Create 20 random Matches with 2 Match Results each
        // Generate sequentially to properly compute ELO scores
        for ($i = 0; $i < 20; $i++) {
            $teams = TeamEntityFactory::randomSet(2);
            $matchEntity = MatchEntityFactory::createOne();
            $matchEntity->timestamp = new DateTimeImmutable('-' . (20 - $i) . ' days');

            $result1 = MatchResultEntityFactory::createOne([
                'match' => $matchEntity,
                'team' => $teams[0],
                'teamColor' => 'red',
            ]);

            $result2 = MatchResultEntityFactory::createOne([
                'match' => $matchEntity,
                'team' => $teams[1],
                'teamColor' => 'green',
            ]);

            $matchEntity->addResult($result1);
            $matchEntity->addResult($result2);

            // Optionally record who played (participants are not always known)
            if ($i % 4 !== 0) {
                foreach (UserEntityFactory::randomSet(2) as $participant) {
                    $result1->addParticipant($participant);
                }

                foreach (UserEntityFactory::randomSet(2) as $participant) {
                    $result2->addParticipant($participant);
                }
            }

            $this->matchService->applyRatings($matchEntity);

            // Apply new rating to teams
            /** @var TeamEntity $team1 */
            $team1 = $teams[0];
            /** @var TeamEntity $team2 */
            $team2 = $teams[1];

            $team1->score = $result1->newRating;
            $team2->score = $result2->newRating;

            $this->entityManager->persist($team1);
            $this->entityManager->persist($team2);
            $this->entityManager->persist($matchEntity);
            $this->entityManager->flush();
        }

        // 4. Create Private Messages
        // 4a. Direct messages from random users to the test users
        MessageEntityFactory::createMany(5, function () use ($testUser, $tsUser) {
            return [
                'sender' => UserEntityFactory::random(),
                'addressedUsers' => new ArrayCollection([$testUser, $tsUser]),
            ];
        });

        // 4b. Direct messages from the test users to random users (Outbox testing)
        MessageEntityFactory::createMany(3, function () use ($testUser) {
            return [
                'sender' => $testUser,
                'addressedUsers' => new ArrayCollection(UserEntityFactory::randomSet(2)),
            ];
        });

        MessageEntityFactory::createMany(3, function () use ($tsUser) {
            return [
                'sender' => $tsUser,
                'addressedUsers' => new ArrayCollection(UserEntityFactory::randomSet(2)),
            ];
        });

        // 4c. Messages sent to a team the test users are a part of
        $testUserTeam = TeamEntityFactory::createOne([
            'name' => 'Test User Team',
            'owner' => $testUser,
        ]);

        $tsUserTeam = TeamEntityFactory::createOne([
            'name' => 'TS User Team',
            'owner' => $tsUser,
        ]);

        MessageEntityFactory::createMany(4, function () use ($testUserTeam, $tsUserTeam) {
            return [
                'sender' => UserEntityFactory::random(),
                'addressedTeams' => new ArrayCollection([$testUserTeam, $tsUserTeam]),
            ];
        });

        // 4d. A threaded message (reply)
        $originalMessage = MessageEntityFactory::createOne([
            'sender' => UserEntityFactory::random(),
            'addressedUsers' => new ArrayCollection([$testUser, $tsUser]),
            'subject' => 'Discussing tactics',
        ]);

        MessageEntityFactory::createOne([
            'sender' => $testUser,
            'addressedUsers' => new ArrayCollection([$originalMessage->sender, $tsUser]),
            'parent' => $originalMessage,
            'subject' => 'Re: Discussing tactics',
        ]);

        MessageEntityFactory::createOne([
            'sender' => $tsUser,
            'addressedUsers' => new ArrayCollection([$originalMessage->sender, $testUser]),
            'parent' => $originalMessage,
            'subject' => 'Re: Re: Discussing tactics',
        ]);

        // 5. Create News entries
        // 5a. Random news entries by random users, spread over the past weeks
        for ($i = 0; $i < 8; $i++) {
            $newsEntity = NewsEntityFactory::createOne([
                'author' => UserEntityFactory::random(),
            ]);
            $newsEntity->createdAt = new DateTimeImmutable('-' . (8 - $i) . ' weeks');
        }

        // 5b. News entries authored by the test users
        NewsEntityFactory::createOne([
            'title' => 'Welcome to BZOWL',
            'rawContent' => "The **BZOWL** league site has been relaunched. Check out the *Teams* and *Matches* pages!",
            'author' => $testUser,
        ]);

        NewsEntityFactory::createOne([
            'title' => 'New season starting soon',
            'rawContent' => "The new season starts next week.\n\n- Register your team\n- Schedule your matches",
            'author' => $tsUser,
            'authorOverride' => 'League Council',
        ]);

        $this->entityManager->flush();
    }
}
