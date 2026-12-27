<?php

declare(strict_types=1);

namespace App\Story;

use App\Entity\TeamEntity;
use App\Entity\TeamInvitationEntity;
use App\Entity\UserEntity;
use App\Enum\InvitationStatusEnum;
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
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Zenstruck\Foundry\Story;

final class DemoDataStory extends Story
{
    /** Random match history — a league site holds hundreds to thousands of matches. */
    public const int MATCH_COUNT = 500;
    private const array MAPS = ['hix', 'Pillbox', 'Two Castles'];
    private const int MATCHES_PER_DAY = 2;

    /** How long after the match the late fixture match is entered, in days. */
    public const int LATE_ENTRY_DAYS = 85;

    /** Random news history — fewer than matches, but still more than one page. */
    public const int NEWS_COUNT = 30;

    public function __construct(
        private readonly MatchRatingService $matchRatingService,
        private readonly EntityManagerInterface $entityManager,
        #[Autowire(env: 'DEFAULT_URI')]
        private readonly string $defaultUri,
    ) {
    }

    public function build(): void
    {
        // Require DefaultUsersStory so testuser exists
        DefaultUsersStory::load();

        // 1. Create 10 random Teams
        // Our customized TeamEntityFactory automatically creates an owner for each team.
        // One has a fixed name, so tests find a team with matches for several pages
        // (tests/e2e/team_sort.spec.ts); the list's order changes with the ratings.
        TeamEntityFactory::createOne(['name' => 'League Team']);
        TeamEntityFactory::createMany(9);

        // 2. Create 30 random users
        UserEntityFactory::createMany(30);

        // 3. Create a league-sized history of random Matches with 2 Match Results each,
        // enough for several pages of the match list (tests/e2e/match_list.spec.ts).
        // Generate sequentially to properly compute ELO scores: MATCHES_PER_DAY
        // matches per day, one hour apart, the latest ones yesterday.
        for ($i = 0; $i < self::MATCH_COUNT; $i++) {
            $teams = TeamEntityFactory::randomSet(2);
            $daysAgo = (int) ceil((self::MATCH_COUNT - $i) / self::MATCHES_PER_DAY);
            $timestamp = (new DateTimeImmutable('-' . $daysAgo . ' days'))
                ->modify('+' . ($i % self::MATCHES_PER_DAY) . ' hours');
            // Every match knows who entered it, shortly after it was played, and
            // nobody changed it since.
            $enteredBy = UserEntityFactory::random();
            $enteredAt = $timestamp->modify('+2 hours');
            $matchEntity = MatchEntityFactory::createOne([
                'timestamp' => $timestamp,
                'createdBy' => $enteredBy,
                'createdAt' => $enteredAt,
            ]);

            // Roughly every seventh match is a fun match: consequence-free on
            // purpose, so the fixtures exercise the unrated path too.
            if ($i % 7 === 3) {
                $matchEntity->type = MatchTypeEnum::FUN;
            }
            // Not every match says its map.
            $matchEntity->map = self::MAPS[$i % 5] ?? null;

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

        // 3a. The team of the captain1 persona, with a short history against
        // three teams of the random league: the home page's "Your team"
        // (tests/e2e/home.spec.ts) then has a record and a rating line.
        $opponents = TeamEntityFactory::randomSet(3);
        $captainTeam = TeamEntityFactory::createOne([
            'name' => 'Captain Team',
            'owner' => $this->findPersona('captain1'),
        ]);

        foreach ([[40, [5, 3]], [30, [2, 4]], [20, [6, 1]]] as $index => [$daysAgo, $scores]) {
            $this->createFixtureMatch(
                [$captainTeam, $opponents[$index]],
                $scores,
                (new DateTimeImmutable('-' . $daysAgo . ' days'))->modify('+30 minutes'),
                $this->findPersona('referee1'),
            );
        }

        // 3a2. Two teams for looking at "Your team" and the team page by eye
        // (tests/Application/VisualCheckTeamsTest.php). Their opponents come
        // from the random league, never Captain Team, whose record the tests
        // pin. Dated relative to the load, so both are active when the
        // fixtures are loaded (ActivityScore::RECENT_WINDOW).
        // Active Team1: two losses take the rating line below the start, then
        // it climbs; a draw, and a fun match named under "Not counted".
        // Active Team2: one rated match, so its line is the sentence alone.
        $league = array_values(array_filter(
            TeamEntityFactory::repository()->findBy([], ['id' => 'ASC']),
            static fn(TeamEntity $team): bool => $team->id !== $captainTeam->id,
        ));
        if (count($league) < 10) {
            throw new RuntimeException('The visual check teams need 10 league teams as opponents.');
        }
        $activeTeam1 = TeamEntityFactory::createOne([
            'name' => 'Active Team1',
            'owner' => $this->findPersona('viewer1'),
        ]);
        // [days ago, [score, opponent's score]]: lost, lost, won, drawn, won, won, lost, won.
        $history = [
            [44, [2, 5]],
            [39, [1, 4]],
            [34, [6, 3]],
            [29, [3, 3]],
            [24, [5, 2]],
            [19, [4, 1]],
            [14, [2, 3]],
            [9, [6, 4]],
        ];
        foreach ($history as $index => [$daysAgo, $scores]) {
            $this->createFixtureMatch(
                [$activeTeam1, $league[$index]],
                $scores,
                (new DateTimeImmutable('-' . $daysAgo . ' days'))->modify('+45 minutes'),
                $this->findPersona('referee1'),
            );
        }
        $this->createFixtureMatch(
            [$activeTeam1, $league[8]],
            [3, 2],
            (new DateTimeImmutable('-6 days'))->modify('+45 minutes'),
            $this->findPersona('referee1'),
            type: MatchTypeEnum::FUN,
        );
        $activeTeam2 = TeamEntityFactory::createOne([
            'name' => 'Active Team2',
            'owner' => $this->findPersona('viewer2'),
        ]);
        $this->createFixtureMatch(
            [$activeTeam2, $league[9]],
            [5, 3],
            (new DateTimeImmutable('-12 days'))->modify('+45 minutes'),
            $this->findPersona('referee1'),
        );

        // 3a3. Invitations for the invitation notice on the team page
        // (tests/e2e/min_width.spec.ts). Captain Team invites invited1, who is
        // on no team, and invited2, who captains Invited Team; invited1 has
        // declined one from Active Team1, which shows the ended notice.
        $invited1 = $this->findPersona('invited1');
        $invited2 = $this->findPersona('invited2');
        TeamEntityFactory::createOne(['name' => 'Invited Team', 'owner' => $invited2]);
        $this->invite($captainTeam, $invited1);
        $this->invite($captainTeam, $invited2);
        $this->invite($activeTeam1, $invited1)->status = InvitationStatusEnum::DECLINED;
        $this->entityManager->flush();

        // 3a4. Sides without a league team, named after their color (null below): a color
        // against a team moves only the players' ratings, a fun match of two colors
        // names no team at all, and three sides with a color among them count for nothing.
        // Entered before the matches below, which the home page's "Latest results" shows.
        $this->createFixtureMatch(
            [null, 'Color Team A'],
            [8, 4],
            (new DateTimeImmutable('-2 days'))->modify('+2 hours'),
            $this->findPersona('referee1'),
            players: [['player1', 'player2'], ['inbox1', 'teamleader1']],
        );
        $this->createFixtureMatch(
            [null, null],
            [3, 1],
            (new DateTimeImmutable('-6 days'))->modify('+2 hours'),
            $this->findPersona('referee1'),
            type: MatchTypeEnum::FUN,
        );
        $this->createFixtureMatch(
            [TeamEntityFactory::repository()->findOneBy(['name' => 'Color Team A']), 'Color Team B', null],
            [5, 4, 2],
            (new DateTimeImmutable('-7 days'))->modify('+2 hours'),
            $this->findPersona('referee1'),
        );

        // 3b. Two dedicated fixture matches pin the summary states for the E2E match-view
        // tests (tests/e2e/match_show.spec.ts): the random matches above rarely produce a
        // draw, so the draw presentation would otherwise almost never be exercised. Fixed
        // team names (unique) and scores let the tests open each state deterministically;
        // the timestamps sit between the loop's hourly slots so the list order stays clean,
        // and they are recent enough to stay on the first page of the match list.
        // The draw was corrected after it was entered (referee1 typed 5:4, admin1 fixed
        // it to 5:5), the win never was: together they pin both states of the audit
        // footnote below the results.
        $this->createFixtureMatch(
            ['Draw Team A', 'Draw Team B'],
            [5, 4],
            (new DateTimeImmutable('-3 days'))->modify('+2 hours'),
            $this->findPersona('referee1'),
            correctedBy: $this->findPersona('admin1'),
            correctedScores: [5, 5],
        );
        // The win also records who played, two players per side: the match page
        // tests need a results table whose Players column has something to show.
        $this->createFixtureMatch(
            ['Win Team A', 'Win Team B'],
            [7, 2],
            (new DateTimeImmutable('-5 days'))->modify('+2 hours'),
            $testUser,
            players: [['player1', 'player2'], ['referee1', 'testuser']],
        );
        // The unrated anchor: a fun match with fixed teams, so the E2E tests can
        // pin "no Rating column + type badge" deterministically instead of
        // relying on a random match happening to be fun.
        $this->createFixtureMatch(
            ['Fun Team A', 'Fun Team B'],
            [3, 1],
            (new DateTimeImmutable('-4 days'))->modify('+2 hours'),
            $this->findPersona('referee1'),
            type: MatchTypeEnum::FUN,
        );
        // The late entry: played 85 days ago, entered only now (the last match
        // recorded, so the highest id). The home page's "Latest results" lists
        // matches by entry, so it shows on top with "Entered 85 days after the
        // match" (tests/Application/HomePageTest.php), and captain1 finds the
        // own team in it (tests/e2e/home.spec.ts).
        $this->createFixtureMatch(
            [$captainTeam, 'Late Team'],
            [4, 2],
            (new DateTimeImmutable('-' . self::LATE_ENTRY_DAYS . ' days'))->modify('-1 hour'),
            $this->findPersona('referee1'),
            enteredAt: new DateTimeImmutable(),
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

        // 4e. A conversation in the 'player1' persona's inbox, so the theme
        // shots cover a populated inbox and the single-message view (read and
        // unread, direct and threaded) instead of the empty state only. The
        // factory randomizes the read status; this thread pins it instead.
        $player1 = $this->findPersona('player1');
        $player2 = $this->findPersona('player2');
        $referee1 = $this->findPersona('referee1');

        $matchQuestion = MessageEntityFactory::createOne([
            'sender' => $referee1,
            'addressedUsers' => new ArrayCollection([$player1, $player2]),
            'subject' => 'Match on Saturday?',
            'content' => "Hi both,\n\ncan you confirm Saturday, 19:30 UTC on League 1? Standard rules, 30 minutes, official match.\n\nIf you need a later slot, reply here and I will move it to 20:30 UTC.",
            'sentAt' => new DateTimeImmutable('-2 days'),
        ]);

        $matchReply = MessageEntityFactory::createOne([
            'sender' => $player2,
            'addressedUsers' => new ArrayCollection([$referee1, $player1]),
            'parent' => $matchQuestion,
            'subject' => 'Re: Match on Saturday?',
            'content' => "19:30 UTC works for us. We will bring three players.\n\nSee you on League 1!",
            'sentAt' => new DateTimeImmutable('-1 day'),
        ]);

        foreach ([[$matchQuestion, MessageStatusEnum::READ], [$matchReply, MessageStatusEnum::UNREAD]] as [$message, $status]) {
            foreach ($message->recipients as $recipient) {
                if ($recipient->user === $player1) {
                    $recipient->status = $status;
                }
            }
        }

        // 4f. Web addresses in a message (tests/e2e/messages.spec.ts): one of
        // this site, which opens here, one of another site, which opens a new
        // tab, and one of 120 characters without a break, which must wrap.
        MessageEntityFactory::createOne([
            'sender' => $referee1,
            'addressedUsers' => new ArrayCollection([$player1]),
            'subject' => 'Links in a message',
            'content' => sprintf(
                "The teams are listed here: %s/teams\nLast season's replays: https://example.org/replays.\nThe final: %s",
                rtrim($this->defaultUri, '/'),
                str_pad('https://example.org/replays?file=', 120, '0123456789abcdef'),
            ),
            'sentAt' => new DateTimeImmutable('-3 hours'),
        ]);

        // 4g. The fixed inbox of reader1 (tests/e2e/daylight_pages.spec.ts):
        // an older message that is read and a newer one that is not. The
        // factory picks the read status by chance; these two are pinned.
        $reader1 = $this->findPersona('reader1');
        foreach ([
            ['Welcome to the league', '-5 days', MessageStatusEnum::READ],
            ['The next season starts on Monday', '-1 day', MessageStatusEnum::UNREAD],
        ] as [$subject, $sent, $status]) {
            $message = MessageEntityFactory::createOne([
                'sender' => $referee1,
                'addressedUsers' => new ArrayCollection([$reader1]),
                'subject' => $subject,
                'content' => "Hi reader1,\n\nthis message is part of the demo data and never changes.",
                'sentAt' => new DateTimeImmutable($sent),
            ]);
            foreach ($message->recipients as $recipient) {
                if ($recipient->user === $reader1) {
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

    /** An open invitation from the team's captain; it expires two weeks after the load. */
    private function invite(TeamEntity $team, UserEntity $player): TeamInvitationEntity
    {
        $invitation = new TeamInvitationEntity();
        $invitation->team = $team;
        $invitation->inviter = $team->owner;
        $invitation->invitedUser = $player;
        $this->entityManager->persist($invitation);

        return $invitation;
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
     * Creates a match with fixed teams and scores — the deterministic E2E
     * anchors, mirroring the random-match loop above without the random parts.
     * The match is entered two hours after it was played. An optional correction
     * changes the scores a day later, the same way the edit form does, which pins
     * the "last modified" footnote. The type pins
     * rated (official, default) vs. unrated (fun — no ratings are recorded,
     * so the match page shows its type badge instead of the Rating column).
     *
     * @param list<string|TeamEntity|null> $teamNames a new team by name, an existing team, or null: a side without one
     * @param list<int>          $scores          as entered
     * @param list<int>|null     $correctedScores what $correctedBy changes the scores to
     * @param list<list<string>> $players         usernames of who played, one list per team; empty: nobody recorded
     * @param DateTimeImmutable|null $enteredAt   when the match was entered; null: two hours after it was played
     */
    private function createFixtureMatch(
        array $teamNames,
        array $scores,
        DateTimeImmutable $timestamp,
        UserEntity $enteredBy,
        MatchTypeEnum $type = MatchTypeEnum::OFFICIAL,
        ?UserEntity $correctedBy = null,
        ?array $correctedScores = null,
        array $players = [],
        ?DateTimeImmutable $enteredAt = null,
    ): void {
        if (($correctedBy === null) !== ($correctedScores === null)) {
            throw new RuntimeException('A correction needs both who made it and the new scores.');
        }

        // Fixed 30-minute duration (= fullScoreDuration, factor 1): the rating
        // deltas shown on the match page scale with duration, so the E2E anchors
        // only stay deterministic if the duration is pinned too (1200 vs 1200
        // at factor 1 -> +25/−25 for the 7:2 win, ±0 for the 5:5 draw).
        // Entered shortly after the match was played, like the random matches,
        // unless the caller pins a late entry.
        $enteredAt ??= $timestamp->modify('+2 hours');
        $matchEntity = MatchEntityFactory::createOne([
            'timestamp' => $timestamp,
            'duration' => new DateInterval('PT30M'),
            'createdBy' => $enteredBy,
            'createdAt' => $enteredAt,
        ]);
        $matchEntity->type = $type;

        $results = [];
        foreach ($teamNames as $side => $team) {
            $results[$side] = $result = MatchResultEntityFactory::createOne([
                'match' => $matchEntity,
                'team' => is_string($team) ? TeamEntityFactory::createOne(['name' => $team]) : $team,
                'teamColor' => ['red', 'green', 'blue', 'purple'][$side],
                'score' => $scores[$side],
            ]);
            $matchEntity->addResult($result);

            // Recorded before the ratings are applied, so the players get theirs too.
            foreach ($players[$side] ?? [] as $username) {
                $result->addParticipant($this->findPersona($username));
            }
        }

        // Appended after the random history, so the replay window is not empty here:
        // applyRatings replays from this match's timestamp onward (a tail recompute,
        // idempotent) and includes the fixture itself.
        $this->matchRatingService->applyRatings($matchEntity);

        $this->entityManager->persist($matchEntity);
        $this->entityManager->flush();

        if ($correctedBy === null) {
            return;
        }

        // Like MatchController::edit(): change the scores, then replay the ratings.
        // The listener only stamps the editor when someone is logged in, and
        // fixtures load without a user, so the story stamps it itself.
        foreach ($results as $side => $result) {
            $result->score = $correctedScores[$side];
        }
        $this->matchRatingService->applyRatings($matchEntity);
        $matchEntity->setLastModifiedBy($correctedBy);
        $matchEntity->setLastModifiedAt($enteredAt->modify('+1 day'));
        $this->entityManager->flush();
    }
}
