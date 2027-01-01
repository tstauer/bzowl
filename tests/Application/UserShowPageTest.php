<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\MatchEntity;
use App\Entity\MatchResultEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Enum\MatchTypeEnum;
use App\Enum\PermissionEnum;
use App\Enum\UserStatusEnum;
use App\Repository\MatchParticipationRepository;
use App\Repository\UserPresenceRepository;
use App\Repository\UserRepository;
use App\Service\MatchRatingService;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class UserShowPageTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        // One kernel (and DBAL connection) across requests: the entities live
        // only inside the transaction rolled back on teardown.
        $this->client->disableReboot();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->entityManager->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
    }

    public function testTheProfileShowsRecentActivityAndMatchesPlayed(): void
    {
        $player = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => 'player1']);

        $this->client->request('GET', '/users/' . $player->id . '/show');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.dl-grid', 'Activity (last 45 days)');
        self::assertSelectorTextContains('.dl-grid', 'Matches played');
    }

    /** Whoever has several players open tells the browser's tabs apart. */
    public function testTheBrowsersTabNamesThePlayer(): void
    {
        $player = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => 'player1']);

        $this->client->request('GET', '/users/' . $player->id . '/show');

        self::assertPageTitleSame('player1 · BZOWL');
    }

    /**
     * A player who filled in nothing yet (design/daylight README "Player:
     * nothing filled in yet", page player-new): "no team" in grey as in the
     * list, and the time zone row says "not set", so whoever plans a match
     * knows to ask.
     */
    public function testAPlayerWithNothingFilledInShowsNoTeamAndNoTimeZone(): void
    {
        $player = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => 'player1']);
        self::assertNull($player->team, 'Fixture: player1 has no team.');
        $player->timezone = null;
        $this->entityManager->flush();

        $crawler = $this->client->request('GET', '/users/' . $player->id . '/show');

        self::assertResponseIsSuccessful();
        $rows = [];
        $crawler->filter('.dl-grid dt')->each(function ($dt) use (&$rows): void {
            $rows[trim($dt->text())] = $dt->nextAll()->first();
        });
        self::assertSame('no team', trim($rows['Team']->filter('span.no-value')->text()));
        self::assertCount(0, $rows['Team']->filter('a'));
        self::assertArrayHasKey('Time zone', $rows);
        self::assertSame('not set', trim($rows['Time zone']->filter('span.no-value')->text()));
        self::assertStringNotContainsString('(teamless)', $crawler->filter('main')->text());
        foreach (array_keys($rows) as $label) {
            self::assertStringEndsNotWith(':', $label, 'labels without a colon, as the reference');
        }
    }

    public function testATimeZoneShowsByItsName(): void
    {
        $player = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => 'player1']);
        $player->timezone = 'America/New_York';
        $this->entityManager->flush();

        $crawler = $this->client->request('GET', '/users/' . $player->id . '/show');

        // As the time zone field lists it (the user, 2026-12-16).
        $dt = $crawler->filter('.dl-grid dt')->reduce(static fn ($dt): bool => trim($dt->text()) === 'Time zone');
        self::assertSame('America / New York', trim($dt->nextAll()->first()->text()));
    }

    /**
     * The player's matches, by 10 as on the team page (design/daylight README
     * "Player page: many matches, pages of 10"): newest entry first, each for
     * the team the player played for, with the player's own rating change.
     */
    public function testThePlayersMatchesPageByTen(): void
    {
        $player = $this->persistPlayerWithMatches();
        $participations = static::getContainer()->get(MatchParticipationRepository::class)->findPlayerHistory($player->id);
        $total = count($participations);
        self::assertGreaterThan(10, $total, 'The player needs more than one page of matches.');

        $crawler = $this->client->request('GET', '/users/' . $player->id . '/show');

        self::assertResponseIsSuccessful();
        $section = $crawler->filter('section[aria-labelledby="player-matches-title"]');
        self::assertSame(sprintf('Recent matches (%d)', $total), trim($section->filter('#player-matches-title')->text()));
        self::assertSame(sprintf('Matches with %s in the line-up.', $player->username), trim($section->filter('.section-lede')->text()));
        $rows = $section->filter('table tbody tr');
        self::assertCount(10, $rows);
        self::assertSame(sprintf('Matches 1 to 10 of %d', $total), trim($section->filter('.pagination__status')->text()));

        // Newest entry first: the highest match numbers.
        $byMatch = [];
        foreach ($participations as $participation) {
            $byMatch[(int) $participation->matchResult->match->id] = $participation;
        }
        krsort($byMatch);
        $expected = array_slice($byMatch, 0, 10, true);
        self::assertSame(
            array_map(static fn (int $id): string => '#' . $id, array_keys($expected)),
            $rows->each(static fn ($row): string => trim($row->filter('td')->first()->text())),
        );

        $first = reset($expected);
        $row = $rows->first();
        self::assertStringContainsString('for ' . $first->matchResult->team->name, $row->filter('th')->text());
        if ($first->newRating !== null && $first->oldRating !== null && $first->matchResult->match->type->isRated()) {
            $change = $first->newRating - $first->oldRating;
            $signed = $change > 0 ? '+' . $change : ($change < 0 ? '−' . abs($change) : '±0');
            self::assertSame($signed, trim($row->filter('.rating-change')->text()));
        }

        $crawler = $this->client->request('GET', '/users/' . $player->id . '/show?page=2');
        self::assertCount(min(10, $total - 10), $crawler->filter('section[aria-labelledby="player-matches-title"] table tbody tr'));

        $this->client->request('GET', '/users/' . $player->id . '/show?page=' . (intdiv($total - 1, 10) + 2));
        self::assertResponseStatusCodeSame(404);
    }

    /**
     * The player's rating in the card after the team, their record, and the
     * rating line (design/daylight README "Player page: statistics", "Player
     * page: rating", "Player page: the rating in the card"): the team page's
     * parts, counted from the matches the player was in the line-up of.
     */
    public function testRatingStatisticsAndTheLineComeFromThePlayersOwnMatches(): void
    {
        $player = $this->persistPlayerWithMatches();
        $counts = ['Won' => 0, 'Drawn' => 0, 'Lost' => 0];
        $steps = [];
        $start = null;
        foreach (static::getContainer()->get(MatchParticipationRepository::class)->findPlayerHistory($player->id) as $participation) {
            $own = $participation->matchResult;
            $match = $own->match;
            if ($match->type === MatchTypeEnum::OFFICIAL && $match->results->count() === 2) {
                $other = $match->results->filter(static fn ($result): bool => $result !== $own)->first();
                $counts[['Lost', 'Drawn', 'Won'][($own->score <=> $other->score) + 1]]++;
            }
            if ($match->type->isRated() && $participation->newRating !== null) {
                $start ??= $participation->oldRating;
                $steps[] = $participation->newRating;
            }
        }
        self::assertGreaterThan(1, count($steps), 'The player needs rated matches.');

        $crawler = $this->client->request('GET', '/users/' . $player->id . '/show');

        $labels = $crawler->filter('.dl-grid dt')->each(static fn ($dt): string => trim($dt->text()));
        self::assertSame(['Team', 'Rating'], array_slice($labels, 0, 2));
        $now = (string) end($steps);
        self::assertSame($now, trim($crawler->filter('.dl-grid dd')->eq(1)->filter('.rating .rating__num')->text()));

        $stats = $crawler->filter('section[aria-labelledby="player-stats-title"]');
        self::assertSame('Statistics', trim($stats->filter('h2')->text()));
        $shown = [];
        $stats->filter('.stats__item[data-outcome]')->each(static function ($item) use (&$shown): void {
            $shown[trim($item->filter('dt')->text())] = (int) $item->filter('.stats__count')->text();
        });
        self::assertSame($counts, $shown);
        self::assertSame((string) array_sum($counts), trim($stats->filter('.stats__item--total dd')->text()));

        $rating = $crawler->filter('section[aria-labelledby="player-rating-title"]');
        self::assertSame(
            'A player’s rating moves only in rated matches with them in the line-up, against the other side’s average player rating. It starts at 1200, like a team’s.',
            trim($rating->filter('.section-lede')->text()),
        );
        self::assertStringContainsString(sprintf('From 1200 at the start to %s now', $now), $rating->filter('.rline__summary')->text());
        self::assertCount(4, $rating->filter('svg.rline__svg'));
        $tips = json_decode((string) $rating->filter('figure.rline')->attr('data-tips'), true);
        self::assertCount(count($steps), $tips);
        self::assertStringContainsString(' for ', $tips[0], 'each tip names the team the player played for');
        self::assertStringEndsWith('now ' . $now, end($tips));

        // The order of the page: the card, the record, the matches, the rating.
        self::assertSame(
            ['player-stats-title', 'player-matches-title', 'player-rating-title'],
            $crawler->filter('main section.page-section')->each(static fn ($section): string => (string) $section->attr('aria-labelledby')),
        );
    }

    /** "+12 to 1192": the rating each match led to (README "Player page: the rating after each match"). */
    public function testEachRatedMatchSaysTheRatingItLedTo(): void
    {
        $player = $this->persistPlayerWithMatches();
        $after = [];
        foreach (static::getContainer()->get(MatchParticipationRepository::class)->findPlayerHistory($player->id) as $participation) {
            $rated = $participation->matchResult->match->type->isRated() && $participation->newRating !== null;
            $after['#' . $participation->matchResult->match->id] = $rated ? 'to ' . $participation->newRating : null;
        }

        $rows = $this->client->request('GET', '/users/' . $player->id . '/show')
            ->filter('section[aria-labelledby="player-matches-title"] table tbody tr');

        self::assertCount(10, $rows);
        $rows->each(static function ($row) use ($after): void {
            $to = $row->filter('td.team-matches__change .rating-after');
            self::assertSame($after[trim($row->filter('td')->first()->text())], $to->count() === 0 ? null : trim($to->text()));
        });
    }

    /** design/daylight README "Own player page"; "You" comes from the browser (tests/e2e/user_show.spec.ts). */
    public function testTheOwnPageSaysEditProfileAndAnAdminEdit(): void
    {
        $users = static::getContainer()->get(UserRepository::class);
        $player = $users->findOneBy(['username' => 'player1']);
        $buttons = function (string $viewer) use ($users, $player): array {
            $this->client->loginUser($users->findOneBy(['username' => $viewer]));

            return $this->client->request('GET', '/users/' . $player->id . '/show')
                ->filter('.page-actions .btn--primary')->each(static fn ($button): string => trim($button->text()));
        };

        self::assertSame(['Edit profile'], $buttons('player1'));
        self::assertSame(['Edit'], $buttons('admin1'));
    }

    /** design/daylight README "Player page for an admin": private, so in a box that says so. */
    public function testAdminCommentsStandInABoxOfTheirOwnForAdminsOnly(): void
    {
        $player = $this->persistUser();
        $player->adminComments = "Earlier name: dusty\nSame forum account";
        $this->entityManager->flush();
        $users = static::getContainer()->get(UserRepository::class);
        $url = '/users/' . $player->id . '/show';

        $this->client->loginUser($users->findOneBy(['username' => 'player1']));
        $crawler = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('dusty', $crawler->html());
        self::assertCount(0, $crawler->filter('#player-admin-title'));

        $this->client->loginUser($users->findOneBy(['username' => 'admin1']));
        $crawler = $this->client->request('GET', $url);
        $box = $crawler->filter('section[aria-labelledby="player-admin-title"]');
        self::assertSame('Admin comments', trim($box->filter('h2')->text()));
        self::assertSame('Visible to admins only.', trim($box->filter('.section-lede')->text()));
        self::assertSame("Earlier name: dusty\nSame forum account", trim($box->filter('.pre-wrap')->text(null, false)));
        self::assertStringNotContainsString('dusty', $crawler->filter('.dl-grid')->text());
        self::assertSame('player-admin-title', $crawler->filter('main section.page-section')->first()->attr('aria-labelledby'), 'before the statistics');
    }

    public function testAPlayerWithoutARatedMatchStandsAtTheStart(): void
    {
        $player = $this->persistUser();

        $crawler = $this->client->request('GET', '/users/' . $player->id . '/show');

        self::assertSame('1200', trim($crawler->filter('.dl-grid dd')->eq(1)->filter('.rating__num')->text()));
        $stats = $crawler->filter('section[aria-labelledby="player-stats-title"]');
        self::assertSame('No official two-team match yet.', trim($stats->filter('.team-empty')->text()));
        self::assertCount(0, $stats->filter('.stats, .stats__note'), 'without a match there is nothing to explain');
        $rating = $crawler->filter('section[aria-labelledby="player-rating-title"]');
        self::assertSame(
            sprintf('No rated match yet: %s stands at the start rating of 1200.', $player->username),
            trim($rating->filter('.team-empty')->text()),
        );
        self::assertCount(0, $rating->filter('figure'));
    }

    public function testAPlayerWithoutMatchesSaysSo(): void
    {
        $player = $this->persistUser();

        $crawler = $this->client->request('GET', '/users/' . $player->id . '/show');

        $section = $crawler->filter('section[aria-labelledby="player-matches-title"]');
        self::assertSame('No matches yet. A match shows up here as soon as its result is recorded.', trim($section->filter('.team-empty')->text()));
        self::assertSame('Recent matches', trim($section->filter('#player-matches-title')->text()), 'no count without a match');
        self::assertCount(0, $section->filter('.section-lede'), 'no line about a list that is not there');
        self::assertCount(0, $section->filter('table'));
    }

    /**
     * "Last seen" with the player list's value (the last visit), then "Joined"
     * as a month (design/daylight README "Player page: last seen, time zone,
     * joined, invite").
     */
    public function testLastSeenAndJoinedFollowTheTimeZone(): void
    {
        $player = $this->persistUser();
        $seen = new \DateTimeImmutable('-2 hours');
        static::getContainer()->get(UserPresenceRepository::class)->touch($player, $seen);

        $crawler = $this->client->request('GET', '/users/' . $player->id . '/show');

        $labels = $crawler->filter('.dl-grid dt')->each(static fn ($dt): string => trim($dt->text()));
        $zone = array_search('Time zone', $labels, true);
        self::assertSame(['Last seen', 'Joined'], array_slice($labels, $zone + 1, 2));
        $value = static fn (string $label) => $crawler->filter('.dl-grid dt')->eq(array_search($label, $labels, true))->nextAll()->first();
        $time = $value('Last seen')->filter('time');
        self::assertSame('ago', $time->attr('data-when-style-value'));
        self::assertSame($seen->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s+00:00'), $time->attr('datetime'));
        self::assertSame('month', $value('Joined')->filter('time')->attr('data-when-style-value'));
    }

    public function testAPlayerNeverSeenReadsNever(): void
    {
        $player = $this->persistUser();

        $crawler = $this->client->request('GET', '/users/' . $player->id . '/show');

        $dt = $crawler->filter('.dl-grid dt')->reduce(static fn ($dt): bool => trim($dt->text()) === 'Last seen');
        self::assertSame('Never', trim($dt->nextAll()->first()->text()));
    }

    public function testACaptainSeesInviteOnThePageOfAPlayerOnAnotherTeam(): void
    {
        // Anyone may be invited; accepting needs no team (docs/domain/teams.md).
        $captain = $this->persistCaptain();
        $player = $this->persistCaptain();

        $this->viewAs($captain, $player);

        self::assertSelectorTextContains('.page-actions', 'Invite to team');
        // A link to the page that asks first, not a button that sends at once.
        $link = $this->client->getCrawler()->filter('.page-actions a.player-invite');
        self::assertSame(sprintf('/users/%d/invite', $player->id), $link->attr('href'));
        self::assertCount(0, $this->client->getCrawler()->filter('.page-actions form.player-invite'));
    }

    /**
     * "Invite to team" asks first (design/daylight README "Player page: last
     * seen, time zone, joined, invite", page player-invite): what happens,
     * then "Send invitation" and Cancel back to the player.
     */
    public function testThePageAsksBeforeTheInvitationGoesOut(): void
    {
        $captain = $this->persistCaptain();
        $player = $this->persistUser();
        $this->viewAs($captain, $player);

        $crawler = $this->client->request('GET', sprintf('/users/%d/invite', $player->id));

        self::assertResponseIsSuccessful();
        $team = $captain->team->name;
        $name = $player->username;
        self::assertSame(['Players', $name, 'Invite'], $crawler->filter('nav.breadcrumb li')->each(static fn ($li): string => trim($li->text())));
        self::assertSame(sprintf('Invite %s to %s?', $name, $team), trim($crawler->filter('main h1')->text()));
        self::assertSame('What happens', trim($crawler->filter('main h2')->text()));
        $lines = $crawler->filter('main ul li')->each(static fn ($li): string => preg_replace('/\s+/', ' ', trim($li->text())));
        self::assertSame(sprintf('%s gets a private message from you and can accept or decline.', $name), $lines[0]);
        self::assertSame(sprintf('If %s accepts, they join %s right away.', $name, $team), $lines[1]);
        self::assertMatchesRegularExpression('/^The invitation expires after 14 days, on [A-Z][a-z]{2} \d{1,2} [A-Z][a-z]{2}( \d{4})?\.$/', $lines[2]);
        self::assertSame(sprintf('Until %s answers or it expires, your team sees it under Pending invitations, with your name. Only the captain or an admin can revoke it.', $name), $lines[3]);

        $form = $crawler->filter(sprintf('main form[method="post"][action="/users/%d/invite"]', $player->id));
        // An optional note, sent in the same private message.
        $note = $form->filter('textarea[name="note"]');
        self::assertSame('500', $note->attr('maxlength'));
        self::assertSame('', $note->text());
        self::assertSame(sprintf('Note to %s optional', $name), preg_replace('/\s+/', ' ', trim($form->filter(sprintf('label[for="%s"]', $note->attr('id')))->text())));
        self::assertSame('Sent with the invitation, for example when your team plays. Up to 500 characters.', trim($form->filter('#' . $note->attr('aria-describedby'))->text()));
        self::assertSame('Send invitation', trim($form->filter('button[type="submit"] .btn__label')->text()));
        self::assertSame(sprintf('/users/%d/show', $player->id), $crawler->filter('main .form-actions a.btn--quiet')->attr('href'));
    }

    public function testForAPlayerOnATeamItSaysTheyMustLeaveFirst(): void
    {
        $captain = $this->persistCaptain();
        $player = $this->persistCaptain();
        $this->viewAs($captain, $player);

        $crawler = $this->client->request('GET', sprintf('/users/%d/invite', $player->id));

        $line = preg_replace('/\s+/', ' ', trim($crawler->filter('main ul li')->eq(1)->text()));
        self::assertSame(sprintf('%s is on %s and can accept only after leaving it; once they accept, they join %s right away.', $player->username, $player->team->name, $captain->team->name), $line);
    }

    public function testNoPageThatAsksForSomeoneWhoMayNotInvite(): void
    {
        $captain = $this->persistCaptain();
        $this->viewAs($captain, $captain);

        $this->client->request('GET', sprintf('/users/%d/invite', $captain->id));

        self::assertResponseStatusCodeSame(403);
    }

    public function testNoInviteOnThePageOfAnInactivePlayer(): void
    {
        // Only active players, as "Send message" (the user, 2026-11-06).
        $captain = $this->persistCaptain();
        foreach ([UserStatusEnum::LOGIN_DISABLED, UserStatusEnum::DELETED] as $status) {
            $player = $this->persistUser();
            $player->status = $status;
            $this->entityManager->flush();

            $this->viewAs($captain, $player);

            self::assertSelectorTextNotContains('main', 'Invite to team', $status->value);
        }
    }

    public function testNoInviteOnATeammatesPage(): void
    {
        $captain = $this->persistCaptain();
        $teammate = $this->persistUser();
        $teammate->team = $captain->team;
        $captain->team->members->add($teammate);
        $this->entityManager->flush();

        $this->viewAs($captain, $teammate);

        self::assertSelectorTextNotContains('main', 'Invite to team');
    }

    public function testNoInviteOnTheOwnPage(): void
    {
        $captain = $this->persistCaptain();

        $this->viewAs($captain, $captain);

        self::assertSelectorTextNotContains('main', 'Invite to team');
    }

    public function testNoInviteWithoutATeamOfOnesOwn(): void
    {
        $viewer = $this->persistUser();
        $player = $this->persistUser();

        $this->viewAs($viewer, $player);

        self::assertSelectorTextNotContains('main', 'Invite to team');
    }

    public function testNoInviteFromADeactivatedTeam(): void
    {
        // Dropping the "player has no team" condition must not loosen this.
        $captain = $this->persistCaptain();
        $captain->team->isDeactivated = true;
        $this->entityManager->flush();
        $player = $this->persistCaptain();

        $this->viewAs($captain, $player);

        self::assertSelectorTextNotContains('main', 'Invite to team');
    }

    private function viewAs(UserEntity $viewer, UserEntity $player): void
    {
        // A real login gets these from the group mapping in config/services.yaml.
        $viewer->setPermissions([PermissionEnum::USER_VIEW->value, PermissionEnum::TEAM_VIEW->value]);
        $this->entityManager->flush();
        $this->client->request('GET', '/login/test/' . $viewer->username);
        self::assertResponseRedirects('/');

        $this->client->request('GET', sprintf('/users/%d/show', $player->id));
        self::assertResponseIsSuccessful();
    }

    /**
     * A player with twelve matches, more than one page of ten. The fixtures draw
     * their line-ups at random, so no player there has a known number of matches.
     */
    private function persistPlayerWithMatches(): UserEntity
    {
        $player = $this->persistCaptain();
        $opponent = $this->persistCaptain();
        $ratings = static::getContainer()->get(MatchRatingService::class);
        // Won, lost, and drawn, oldest first. The tenth is a fun match, so the
        // first page also has a row without a rating.
        $scores = [[5, 3], [1, 4], [2, 2], [6, 2], [3, 5], [4, 1], [0, 2], [3, 3], [7, 4], [2, 1], [1, 3], [5, 2]];
        foreach ($scores as $index => [$own, $other]) {
            $match = new MatchEntity($opponent);
            $match->timestamp = new DateTimeImmutable(sprintf('-%d hours', count($scores) - $index));
            $match->type = $index === 9 ? MatchTypeEnum::FUN : MatchTypeEnum::OFFICIAL;
            foreach ([[$player, $own], [$opponent, $other]] as [$captain, $score]) {
                $result = new MatchResultEntity();
                $result->team = $captain->team;
                $result->score = $score;
                $result->addParticipant($captain);
                $match->addResult($result);
            }
            $ratings->applyRatings($match);
            $this->entityManager->persist($match);
            $this->entityManager->flush();
        }
        // The page reads the matches from the database, not from memory.
        $this->entityManager->clear();

        return $this->entityManager->find(UserEntity::class, $player->id);
    }

    private function persistCaptain(): UserEntity
    {
        $captain = $this->persistUser();
        $team = new TeamEntity($captain);
        $team->name = 'user-show-' . bin2hex(random_bytes(4));
        $team->members->add($captain);
        $captain->team = $team;
        $this->entityManager->persist($team);
        $this->entityManager->flush();

        return $captain;
    }

    private function persistUser(): UserEntity
    {
        $user = new UserEntity();
        $user->username = 'user-show-' . bin2hex(random_bytes(4));
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }
}
