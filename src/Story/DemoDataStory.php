<?php

declare(strict_types=1);

namespace App\Story;

use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Enum\MatchTypeEnum;
use App\Enum\MessageStatusEnum;
use App\Factory\MatchEntityFactory;
use App\Factory\MatchResultEntityFactory;
use App\Factory\MessageEntityFactory;
use App\Factory\NewsEntityFactory;
use App\Factory\TeamEntityFactory;
use App\Factory\UserEntityFactory;
use App\Service\MatchRatingService;
use DateInterval;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\EntityManagerInterface;
use RuntimeException;
use Zenstruck\Foundry\Story;

final class DemoDataStory extends Story
{
    /** Random match history — a league site holds hundreds to thousands of matches. */
    public const int MATCH_COUNT = 500;
    private const int MATCHES_PER_DAY = 2;

    /** Random news history — fewer than matches, but still more than one page. */
    public const int NEWS_COUNT = 30;

    public function __construct(
        private readonly MatchRatingService $matchRatingService,
        private readonly EntityManagerInterface $entityManager
    ) {
    }

    public function build(): void
    {
        // Require DefaultUsersStory so testuser exists
        DefaultUsersStory::load();

        // 1. Create 10 random Teams
        // Our customized TeamEntityFactory automatically creates an owner for each team.
        TeamEntityFactory::createMany(10);

        // 2. Create 30 random users
        UserEntityFactory::createMany(30);

        // 3. Create a league-sized history of random Matches with 2 Match Results each,
        // enough for several pages of the match list (tests/e2e/match_list.spec.ts).
        // Generate sequentially to properly compute ELO scores: MATCHES_PER_DAY
        // matches per day, one hour apart, the latest ones yesterday.
        for ($i = 0; $i < self::MATCH_COUNT; $i++) {
            $teams = TeamEntityFactory::randomSet(2);
            $daysAgo = (int) ceil((self::MATCH_COUNT - $i) / self::MATCHES_PER_DAY);
            $matchEntity = MatchEntityFactory::createOne([
                'timestamp' => (new DateTimeImmutable('-' . $daysAgo . ' days'))
                    ->modify('+' . ($i % self::MATCHES_PER_DAY) . ' hours'),
            ]);

            // Roughly every seventh match is a fun match: consequence-free on
            // purpose, so the fixtures exercise the unrated path too.
            if ($i % 7 === 3) {
                $matchEntity->type = MatchTypeEnum::FUN;
            }

            // Record who entered the match; every fifth stays null to mirror legacy data
            // that predates the last_modified_by column being populated.
            if ($i % 5 !== 0) {
                $matchEntity->setLastModifiedBy(UserEntityFactory::random());
                // Entered shortly after the match was played.
                $matchEntity->setLastModifiedAt($matchEntity->timestamp->modify('+2 hours'));
            }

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

            // Matches are generated in chronological order, so each replay
            // window is empty and this only rates the new match itself.
            $this->matchRatingService->applyRatings($matchEntity);

            // Team ratings are derived from the match history, nothing to write back
            $this->entityManager->persist($matchEntity);
            $this->entityManager->flush();

            // Every flush diffs all managed entities: detach the written history
            // now and then, or the loop slows down quadratically. Nothing above
            // holds on to an entity across iterations.
            if (($i + 1) % 50 === 0) {
                $this->entityManager->clear();
            }
        }

        // Looked up after the loop: clearing the entity manager detaches earlier instances.
        $testUser = UserEntityFactory::repository()->findOneBy(['username' => 'testuser']);
        if (!$testUser) {
            throw new RuntimeException('testuser not found.');
        }

        $tsUser = UserEntityFactory::repository()->findOneBy(['username' => 'ts']);
        if (!$tsUser) {
            throw new RuntimeException('ts test user not found.');
        }

        // 3b. Two dedicated fixture matches pin the summary states for the E2E match-view
        // tests (tests/e2e/match_show.spec.ts): the random matches above rarely produce a
        // draw, so the draw presentation would otherwise almost never be exercised. Fixed
        // team names (unique) and scores let the tests open each state deterministically;
        // the timestamps sit between the loop's hourly slots so the list order stays clean,
        // and they are recent enough to stay on the first page of the match list.
        $this->createFixtureMatch(
            ['Draw Team A', 'Draw Team B'],
            [5, 5],
            (new DateTimeImmutable('-3 days'))->modify('+2 hours'),
        );
        $this->createFixtureMatch(
            ['Win Team A', 'Win Team B'],
            [7, 2],
            (new DateTimeImmutable('-5 days'))->modify('+2 hours'),
            $testUser,
        );
        // The unrated anchor: a fun match with fixed teams, so the E2E tests can
        // pin "no Rating column + type badge" deterministically instead of
        // relying on a random match happening to be fun.
        $this->createFixtureMatch(
            ['Fun Team A', 'Fun Team B'],
            [3, 1],
            (new DateTimeImmutable('-4 days'))->modify('+2 hours'),
            type: MatchTypeEnum::FUN,
        );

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
            'subject' => 'Re: Discussing tactics',
        ]);

        // 4e. A conversation in the 'player' persona's inbox, so the theme
        // shots cover a populated inbox and the single-message view (read and
        // unread, direct and threaded) instead of the empty state only. The
        // factory randomizes the read status; this thread pins it instead.
        $player = $this->findPersona('player');
        $player2 = $this->findPersona('player2');
        $referee = $this->findPersona('referee');

        $matchQuestion = MessageEntityFactory::createOne([
            'sender' => $referee,
            'addressedUsers' => new ArrayCollection([$player, $player2]),
            'subject' => 'Match on Saturday?',
            'content' => "Hi both,\n\ncan you confirm Saturday, 19:30 UTC on League 1? Standard rules, 30 minutes, official match.\n\nIf you need a later slot, reply here and I will move it to 20:30 UTC.",
            'sentAt' => new DateTimeImmutable('-2 days'),
        ]);

        $matchReply = MessageEntityFactory::createOne([
            'sender' => $player2,
            'addressedUsers' => new ArrayCollection([$referee, $player]),
            'parent' => $matchQuestion,
            'subject' => 'Re: Match on Saturday?',
            'content' => "19:30 UTC works for us. We will bring three players.\n\nSee you on League 1!",
            'sentAt' => new DateTimeImmutable('-1 day'),
        ]);

        foreach ([[$matchQuestion, MessageStatusEnum::READ], [$matchReply, MessageStatusEnum::UNREAD]] as [$message, $status]) {
            foreach ($message->recipients as $recipient) {
                if ($recipient->user === $player) {
                    $recipient->status = $status;
                }
            }
        }

        // 5. Create News entries
        // 5a. Random news entries by random users, one per week, enough for
        // several pages of the news list (tests/e2e/news_list.spec.ts)
        for ($i = 0; $i < self::NEWS_COUNT; $i++) {
            $newsEntity = NewsEntityFactory::createOne([
                'author' => UserEntityFactory::random(),
            ]);
            $newsEntity->createdAt = new DateTimeImmutable('-' . (self::NEWS_COUNT - $i) . ' weeks');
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

    private function findPersona(string $username): UserEntity
    {
        $user = UserEntityFactory::repository()->findOneBy(['username' => $username]);
        if (!$user) {
            throw new RuntimeException(sprintf('%s persona not found.', $username));
        }

        return $user;
    }

    /**
     * Creates a 2-team match with fixed teams and scores — the deterministic E2E
     * anchors, mirroring the random-match loop above without the random parts.
     * The optional editor pins the "last edited" footnote state; the type pins
     * rated (official, default) vs. unrated (fun — no ratings are recorded,
     * so the match page shows its type badge instead of the Rating column).
     *
     * @param list<string> $teamNames
     * @param list<int>    $scores
     */
    private function createFixtureMatch(
        array $teamNames,
        array $scores,
        DateTimeImmutable $timestamp,
        ?UserEntity $editor = null,
        MatchTypeEnum $type = MatchTypeEnum::OFFICIAL,
    ): void {
        [$teamA, $teamB] = array_map(
            static fn(string $name) => TeamEntityFactory::createOne(['name' => $name]),
            $teamNames,
        );

        // Fixed 30-minute duration (= fullScoreDuration, factor 1): the rating
        // deltas shown on the match page scale with duration, so the E2E anchors
        // only stay deterministic if the duration is pinned too (1200 vs 1200
        // at factor 1 -> +25/−25 for the 7:2 win, ±0 for the 5:5 draw).
        $matchEntity = MatchEntityFactory::createOne([
            'timestamp' => $timestamp,
            'duration' => new DateInterval('PT30M'),
        ]);
        $matchEntity->type = $type;

        if ($editor !== null) {
            $matchEntity->setLastModifiedBy($editor);
            // Entered shortly after the match was played, like the random matches.
            $matchEntity->setLastModifiedAt($timestamp->modify('+2 hours'));
        }

        $result1 = MatchResultEntityFactory::createOne([
            'match' => $matchEntity,
            'team' => $teamA,
            'teamColor' => 'red',
            'score' => $scores[0],
        ]);

        $result2 = MatchResultEntityFactory::createOne([
            'match' => $matchEntity,
            'team' => $teamB,
            'teamColor' => 'green',
            'score' => $scores[1],
        ]);

        $matchEntity->addResult($result1);
        $matchEntity->addResult($result2);

        // Appended after the random history, so the replay window is not empty here:
        // applyRatings replays from this match's timestamp onward (a tail recompute,
        // idempotent) and includes the fixture itself.
        $this->matchRatingService->applyRatings($matchEntity);

        $this->entityManager->persist($matchEntity);
        $this->entityManager->flush();
    }
}
