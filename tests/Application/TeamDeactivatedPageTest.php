<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\MatchEntity;
use App\Entity\MatchResultEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Repository\UserRepository;
use App\Service\TeamService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The page of a deactivated team stays readable for everyone, as the
 * reference's team-deactivated (design/daylight/README.md "Deactivated
 * team"): match lists and tables link to it. It says the team is deactivated
 * and not ranked, and only what the app knows: no date or name of who did it,
 * since the app does not store them yet.
 */
final class TeamDeactivatedPageTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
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

    public function testTheTeamPageIsReadableWithItsBreadcrumbAndMatches(): void
    {
        $team = $this->deactivatedTeam(matches: 2);

        $crawler = $this->client->request('GET', sprintf('/teams/%d/show', $team->id));

        self::assertResponseIsSuccessful();
        self::assertSame(['Teams'], $crawler->filter('nav[aria-label="Breadcrumb"] a')->each(static fn(Crawler $a): string => trim($a->text())));
        self::assertSame($team->name, trim($crawler->filter('nav[aria-label="Breadcrumb"] [aria-current="page"]')->text()));
        self::assertSame($team->name, trim($crawler->filter('h1')->text()));
        self::assertSame('Recent matches (2)', trim($crawler->filter('#team-matches-title')->text()));
    }

    public function testTheHeadSaysDeactivatedAndNotRanked(): void
    {
        $crawler = $this->client->request('GET', sprintf('/teams/%d/show', $this->deactivatedTeam()->id));

        $meta = $crawler->filter('.team-head__meta');
        self::assertSame('Deactivated', trim($meta->filter('.badge--quiet')->text()));
        self::assertCount(1, $meta->filter('.rating'));
        self::assertStringEndsWith('· not ranked', $this->squash($meta->text()));
        self::assertStringNotContainsString('rank 1', $meta->text());
        self::assertStringNotContainsString('member', $meta->text());
    }

    public function testANoticeSaysWhatStays(): void
    {
        $crawler = $this->client->request('GET', sprintf('/teams/%d/show', $this->deactivatedTeam(matches: 2)->id));

        $notice = $crawler->filter('.team-page > .alert--info');
        self::assertSame('This team is deactivated', trim($notice->filter('.alert__title')->text()));
        self::assertSame(
            'Its 2 matches stay in the history and in other teams’ ratings. It is not ranked and has no members. An admin can reactivate it with a new captain.',
            $this->squash($notice->filter('.alert__body > p:not(.alert__title)')->text()),
        );
    }

    public function testAboutTheTeamHoldsWhatTheAppKnows(): void
    {
        $crawler = $this->client->request('GET', sprintf('/teams/%d/show', $this->deactivatedTeam()->id));

        $about = $crawler->filter('section[aria-labelledby="team-about-title"] dl');
        self::assertSame(['Status', 'Founded', 'Members', 'Last rating', 'Last match'], $about->filter('dt')->each(static fn(Crawler $dt): string => trim($dt->text())));
        $values = $about->filter('dd');
        self::assertSame('Deactivated', $this->squash($values->eq(0)->text()));
        self::assertSame('none', $this->squash($values->eq(2)->text()));
        self::assertCount(1, $values->eq(3)->filter('.rating'));
        self::assertStringEndsWith('not ranked while deactivated', $this->squash($values->eq(3)->text()));
    }

    public function testTheRosterSaysWhyItIsEmpty(): void
    {
        $crawler = $this->client->request('GET', sprintf('/teams/%d/show', $this->deactivatedTeam()->id));

        $roster = $crawler->filter('section[aria-labelledby="team-roster-title"]');
        self::assertSame('Roster', trim($roster->filter('#team-roster-title')->text()));
        self::assertSame(
            'No members. Deactivating a team removes everyone from it, the captain too; they can join or found other teams.',
            $this->squash($roster->filter('.team-empty')->text()),
        );
        // team-roster lets a table reach the card's edges; the text needs the padding.
        self::assertCount(0, $crawler->filter('.team-roster'));
    }

    /**
     * Someone can still be on a deactivated team (a join in the very moment
     * of deactivating, older data): then the page says so, not "no members".
     */
    public function testAMemberWhoIsStillOnTheTeamIsShown(): void
    {
        $team = $this->deactivatedTeam();
        $player = new UserEntity();
        $player->username = 'still-here-' . bin2hex(random_bytes(3));
        $player->team = $team;
        $team->members->add($player);
        $this->entityManager->persist($player);
        $this->entityManager->flush();

        $crawler = $this->client->request('GET', sprintf('/teams/%d/show', $team->id));

        self::assertSame('Its one match stays in the history and in other teams’ ratings. It is not ranked. An admin can reactivate it with a new captain.', $this->squash($crawler->filter('.team-page > .alert--info .alert__body > p:not(.alert__title)')->text()));
        self::assertSame('1', $this->squash($crawler->filter('section[aria-labelledby="team-about-title"] dd')->eq(2)->text()));
        self::assertSame([$player->username], $crawler->filter('section[aria-labelledby="team-roster-title"] tbody th a')->each(static fn(Crawler $a): string => trim($a->text())));
    }

    public function testATeamWithoutMatchesSaysNothingAboutThem(): void
    {
        $crawler = $this->client->request('GET', sprintf('/teams/%d/show', $this->deactivatedTeam(matches: 0)->id));

        // A match can no longer show up here, so nothing is promised.
        self::assertSame('Recent matches', trim($crawler->filter('#team-matches-title')->text()));
        self::assertSame('No matches yet.', trim($crawler->filter('#team-matches .team-empty')->text()));

        self::assertSame('It is not ranked and has no members. An admin can reactivate it with a new captain.', $this->squash($crawler->filter('.team-page > .alert--info .alert__body > p:not(.alert__title)')->text()));
    }

    /**
     * Deactivating records when, by whom, and how many members left, so the
     * page can say it as the reference does: "Deactivated on 3 Aug, by
     * Łukasz.W, its captain then" and "none: deactivating removed all 5".
     */
    public function testTheCaptainsDeactivationIsToldWithDateNameAndMembers(): void
    {
        $team = $this->activeTeamOfTeamleader1(withOneMore: true);
        $this->client->request('GET', '/login/test/teamleader1');
        $form = $this->client->request('GET', sprintf('/teams/%d/deactivate', $team->id))->filter('form[name="team_delete"]')->form();
        $this->client->submit($form);
        self::assertResponseRedirects('/teams');

        $crawler = $this->client->request('GET', sprintf('/teams/%d/show', $team->id));

        $about = $crawler->filter('section[aria-labelledby="team-about-title"] dd');
        $status = $about->eq(0);
        self::assertCount(1, $status->filter('time'));
        self::assertMatchesRegularExpression('/^Deactivated on .+, by teamleader1, its captain then$/', $this->squash($status->text()));
        self::assertSame(sprintf('/users/%d/show', $this->persona('teamleader1')->id), $status->filter('a')->attr('href'));
        self::assertSame('none: deactivating removed all 2', $this->squash($about->eq(2)->text()));
    }

    public function testAnAdminsDeactivationIsNotTheCaptains(): void
    {
        $team = $this->activeTeamOfTeamleader1(withOneMore: false);
        $this->client->request('GET', '/login/test/admin1');
        $form = $this->client->request('GET', sprintf('/teams/%d/deactivate', $team->id))->filter('form[name="team_delete"]')->form();
        $this->client->submit($form);

        $about = $this->client->request('GET', sprintf('/teams/%d/show', $team->id))->filter('section[aria-labelledby="team-about-title"] dd');

        self::assertMatchesRegularExpression('/^Deactivated on .+, by admin1$/', $this->squash($about->eq(0)->text()));
        self::assertSame('none: deactivating removed its one member', $this->squash($about->eq(2)->text()));
    }

    /** A reactivated team keeps no trace of the last deactivation. */
    public function testReactivatingClearsTheRecord(): void
    {
        $team = $this->activeTeamOfTeamleader1(withOneMore: false);
        $service = static::getContainer()->get(TeamService::class);
        $service->deactivateTeam($this->persona('admin1'), $team);
        self::assertNotNull($team->deactivatedAt);

        $newCaptain = new UserEntity();
        $newCaptain->username = 'new-captain-' . bin2hex(random_bytes(3));
        $this->entityManager->persist($newCaptain);
        $service->reactivateTeam($this->persona('admin1'), $team, $newCaptain);

        self::assertNull($team->deactivatedAt);
        self::assertNull($team->deactivatedBy);
        self::assertFalse($team->deactivatedByCaptain);
        self::assertNull($team->deactivatedMemberCount);
    }

    /** Nobody can join, be invited, or see invitations of a deactivated team. */
    public function testThePageLoadsNoInvitationParts(): void
    {
        $this->client->request('GET', '/login/test/player1');
        $crawler = $this->client->request('GET', sprintf('/teams/%d/show', $this->deactivatedTeam()->id));

        self::assertCount(0, $crawler->filter('#team-invitations-section'));
        self::assertCount(0, $crawler->filter('turbo-frame[src*="/invitation-notice"]'));
    }

    public function testAnAdminGetsReactivateAndNothingElse(): void
    {
        $team = $this->deactivatedTeam();
        $this->client->request('GET', '/login/test/admin1');

        $crawler = $this->client->request('GET', sprintf('/teams/%d/actions', $team->id));

        self::assertResponseIsSuccessful();
        $links = $crawler->filter('.page-actions a');
        self::assertSame(['Reactivate'], $links->each(static fn(Crawler $a): string => trim($a->text())));
        self::assertSame(sprintf('/teams/%d/reactivate', $team->id), $links->attr('href'));
    }

    public function testAPlayerGetsNoActions(): void
    {
        $team = $this->deactivatedTeam();
        $this->client->request('GET', '/login/test/player1');

        $crawler = $this->client->request('GET', sprintf('/teams/%d/actions', $team->id));

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('.page-actions a, .page-actions button'));
    }

    private function deactivatedTeam(int $matches = 1): TeamEntity
    {
        $team = new TeamEntity();
        $team->name = 'Night Shift ' . bin2hex(random_bytes(3));
        $team->isDeactivated = true;
        $this->entityManager->persist($team);
        $referee = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => 'referee1']);
        self::assertInstanceOf(UserEntity::class, $referee);
        for ($i = 0; $i < $matches; ++$i) {
            $match = new MatchEntity($referee);
            $result = new MatchResultEntity();
            $result->team = $team;
            $match->addResult($result);
            $this->entityManager->persist($match);
        }
        $this->entityManager->flush();

        return $team;
    }

    /** An active team of teamleader1 (captain and member), with one match. */
    private function activeTeamOfTeamleader1(bool $withOneMore): TeamEntity
    {
        $leader = $this->persona('teamleader1');
        $team = new TeamEntity($leader);
        $team->name = 'Day Shift ' . bin2hex(random_bytes(3));
        $players = [$leader];
        if ($withOneMore) {
            $other = new UserEntity();
            $other->username = 'day-shift-' . bin2hex(random_bytes(3));
            $this->entityManager->persist($other);
            $players[] = $other;
        }
        foreach ($players as $player) {
            $team->members->add($player);
            $player->team = $team;
        }
        $this->entityManager->persist($team);
        $match = new MatchEntity($this->persona('referee1'));
        $result = new MatchResultEntity();
        $result->team = $team;
        $match->addResult($result);
        $this->entityManager->persist($match);
        $this->entityManager->flush();

        return $team;
    }

    private function persona(string $username): UserEntity
    {
        $user = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => $username]);
        self::assertInstanceOf(UserEntity::class, $user);

        return $user;
    }

    private function squash(string $text): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $text));
    }
}
