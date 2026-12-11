<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use App\Enum\UserStatusEnum;
use App\Repository\MatchParticipationRepository;
use App\Repository\UserPresenceRepository;
use App\Repository\UserRepository;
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
        $this->entityManager = static::getContainer()->get('doctrine')->getManager();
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
        $player->timezone = 'Europe/Paris';
        $this->entityManager->flush();

        $crawler = $this->client->request('GET', '/users/' . $player->id . '/show');

        $dt = $crawler->filter('.dl-grid dt')->reduce(static fn ($dt): bool => trim($dt->text()) === 'Time zone');
        self::assertSame('Europe/Paris', trim($dt->nextAll()->first()->text()));
    }

    /**
     * The player's matches, by 10 as on the team page (design/daylight README
     * "Player page: many matches, pages of 10"): newest entry first, each for
     * the team the player played for, with the player's own rating change.
     */
    public function testThePlayersMatchesPageByTen(): void
    {
        $player = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => 'ts']);
        $participations = static::getContainer()->get(MatchParticipationRepository::class)->findPlayerHistory($player->id);
        $total = count($participations);
        self::assertGreaterThan(10, $total, 'Fixture: ts played more than ten matches.');

        $crawler = $this->client->request('GET', '/users/' . $player->id . '/show');

        self::assertResponseIsSuccessful();
        $section = $crawler->filter('section[aria-labelledby="player-matches-title"]');
        self::assertSame(sprintf('Recent matches (%d)', $total), trim($section->filter('#player-matches-title')->text()));
        self::assertSame('Matches with ts in the line-up.', trim($section->filter('.section-lede')->text()));
        $rows = $section->filter('table tbody tr');
        self::assertCount(10, $rows);
        self::assertSame(sprintf('1–10 of %d', $total), trim($section->filter('.pagination__status')->text()));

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

    public function testAPlayerWithoutMatchesSaysSo(): void
    {
        $player = $this->persistUser();

        $crawler = $this->client->request('GET', '/users/' . $player->id . '/show');

        $section = $crawler->filter('section[aria-labelledby="player-matches-title"]');
        self::assertSame('No matches yet. A match shows up here as soon as its result is recorded.', trim($section->filter('.team-empty')->text()));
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

        self::assertSelectorTextContains('.page-actions', 'Invite to Team');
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

            self::assertSelectorTextNotContains('main', 'Invite to Team', $status->value);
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

        self::assertSelectorTextNotContains('main', 'Invite to Team');
    }

    public function testNoInviteOnTheOwnPage(): void
    {
        $captain = $this->persistCaptain();

        $this->viewAs($captain, $captain);

        self::assertSelectorTextNotContains('main', 'Invite to Team');
    }

    public function testNoInviteWithoutATeamOfOnesOwn(): void
    {
        $viewer = $this->persistUser();
        $player = $this->persistUser();

        $this->viewAs($viewer, $player);

        self::assertSelectorTextNotContains('main', 'Invite to Team');
    }

    public function testNoInviteFromADeactivatedTeam(): void
    {
        // Dropping the "player has no team" condition must not loosen this.
        $captain = $this->persistCaptain();
        $captain->team->isDeactivated = true;
        $this->entityManager->flush();
        $player = $this->persistCaptain();

        $this->viewAs($captain, $player);

        self::assertSelectorTextNotContains('main', 'Invite to Team');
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
