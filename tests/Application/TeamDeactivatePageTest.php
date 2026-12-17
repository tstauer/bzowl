<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\MatchEntity;
use App\Entity\MatchResultEntity;
use App\Entity\TeamEntity;
use App\Entity\TeamInvitationEntity;
use App\Entity\UserEntity;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The page that deactivates a team with matches, as the reference's
 * team-deactivate (design/daylight/README.md "Team deactivate"): breadcrumb,
 * the question as its title, the team in a table, a red button that names the
 * team, and a quiet Cancel back to the team page.
 */
final class TeamDeactivatePageTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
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

    /**
     * Deactivate carries the slashed power symbol, as Delete carries its bin,
     * so its warning does not rest on red alone (the user, 2026-12-17).
     */
    public function testTheTeamPageOffersDeactivateWithTheSwitchedOffSymbol(): void
    {
        [, $team] = $this->deactivatePage();

        $crawler = $this->client->request('GET', sprintf('/teams/%d/actions', $team->id));
        $button = $crawler->filter(sprintf('.page-actions a.btn--danger[href="/teams/%d/deactivate"]', $team->id));

        self::assertCount(1, $button);
        self::assertSame('Deactivate', trim($button->text()));
        $icon = $button->filter('svg');
        self::assertCount(1, $icon);
        self::assertSame('true', $icon->attr('aria-hidden'));
        self::assertStringContainsString('M2 2l20 20', $button->html(), 'the slash of power-off');
    }

    public function testTheBreadcrumbLeadsBackToTheTeamsAndTheTeam(): void
    {
        [$crawler, $team] = $this->deactivatePage();

        $links = $crawler->filter('nav[aria-label="Breadcrumb"] a');
        self::assertSame(['Teams', $team->name], $links->each(static fn(Crawler $a): string => trim($a->text())));
        self::assertSame(['/teams', sprintf('/teams/%d/show', $team->id)], $links->extract(['href']));
        self::assertSame('Deactivate', trim($crawler->filter('nav[aria-label="Breadcrumb"] [aria-current="page"]')->text()));
    }

    public function testTheTitleAsksTheQuestion(): void
    {
        [$crawler, $team] = $this->deactivatePage();

        self::assertSame(sprintf('Deactivate %s?', $team->name), trim($crawler->filter('h1')->text()));
        self::assertStringStartsWith(sprintf('Deactivate %s?', $team->name), trim($crawler->filter('title')->text()));
        self::assertCount(0, $crawler->filter('main .card h1'));
    }

    public function testTheTableNamesTheTeamInItsRowAndAlignsTheNumbers(): void
    {
        [$crawler, $team] = $this->deactivatePage();

        $table = $crawler->filter('main table');
        self::assertSame('The team you are about to deactivate', trim($table->filter('caption')->text()));
        self::assertSame(['', 'col-num', 'col-num'], $table->filter('thead th[scope="col"]')->each(
            static fn(Crawler $th): string => (string) $th->attr('class'),
        ));
        self::assertSame($team->name, trim($table->filter('tbody th[scope="row"]')->text()));
        self::assertSame(['col-num', 'col-num'], $table->filter('tbody td')->each(static fn(Crawler $td): string => (string) $td->attr('class')));
        self::assertSame('1', trim($table->filter('tbody td')->eq(1)->text()));
    }

    public function testTheRedButtonNamesTheTeamAndCancelIsAQuietLinkToTheTeam(): void
    {
        [$crawler, $team] = $this->deactivatePage();

        self::assertSame(sprintf('Deactivate %s', $team->name), trim($crawler->filter('.form-actions button.btn--danger .btn__label')->text()));
        $cancel = $crawler->filter('.form-actions a.btn--quiet');
        self::assertSame('Cancel', trim($cancel->text()));
        self::assertSame(sprintf('/teams/%d/show', $team->id), $cancel->attr('href'));
    }

    /**
     * Every line holds in the app: the members leave and can go elsewhere,
     * the captain loses the role, the team leaves the list, its matches and
     * ratings stay, open invitations end, and only an admin brings it back.
     * Its page is not found once deactivated, so the reference's "Its page
     * stays readable for everyone" is left out.
     */
    public function testWhatHappensNamesEachConsequenceAndLinksThePlayers(): void
    {
        $member = $this->persistPlayer('Zed');
        $invited = $this->persistPlayer('Ann');
        [$crawler, $team] = $this->deactivatePage(members: [$member], invited: [$invited]);

        $box = $crawler->filter('section[aria-labelledby="what-happens"]');
        self::assertSame('What happens', trim($box->filter('#what-happens')->text()));
        self::assertSame([
            sprintf('All 2 members leave the team: teamleader1, %s. Each can join or found another team.', $member->username),
            'teamleader1 is no longer captain.',
            'The team disappears from the team list.',
            'Its one match stays in the history, and every rating stays as it is.',
            sprintf('The pending invitation to %s can no longer be accepted.', $invited->username),
            'Only an admin can reactivate it, with a new captain.',
        ], self::effectLines($box));
        self::assertSame(
            [sprintf('/users/%d/show', $this->persona('teamleader1')->id), sprintf('/users/%d/show', $member->id), sprintf('/users/%d/show', $invited->id)],
            $box->filter('ul.confirm__list a')->extract(['href']),
        );
        self::assertSame('A team with matches is deactivated, not deleted, so that results and ratings stay correct. Its page stays readable for everyone.', trim($box->filter('.confirm__why')->text()));
        self::assertCount(1, $box->filter('form .form-actions button.btn--danger'));
    }

    public function testOneMemberOneMoreMatchAndNoInvitationsAreSaidSo(): void
    {
        [$crawler] = $this->deactivatePage(matches: 2);

        self::assertSame([
            'Its one member leaves the team: teamleader1. They can join or found another team.',
            'teamleader1 is no longer captain.',
            'The team disappears from the team list.',
            'Its 2 matches stay in the history, and every rating stays as it is.',
            'Only an admin can reactivate it, with a new captain.',
        ], self::effectLines($crawler));
    }

    /** A player with two open invitations is named once. */
    public function testAPlayerInvitedTwiceIsNamedOnce(): void
    {
        $invited = $this->persistPlayer('Ann');
        [$crawler] = $this->deactivatePage(invited: [$invited, $invited]);

        self::assertContains(
            sprintf('The pending invitation to %s can no longer be accepted.', $invited->username),
            self::effectLines($crawler),
        );
    }

    /** The names stand in the sentence as links, so they are escaped first. */
    public function testAPlayerNameWithMarkupStaysText(): void
    {
        $member = $this->persistPlayer('<i>x</i>');
        [$crawler] = $this->deactivatePage(members: [$member]);

        self::assertCount(0, $crawler->filter('ul.confirm__list i'));
        self::assertSame($member->username, trim($crawler->filter('ul.confirm__list a')->eq(1)->text()));
    }

    /** @return list<string> the lines of "What happens", spaces made single */
    private static function effectLines(Crawler $page): array
    {
        return $page->filter('ul.confirm__list > li')->each(static fn(Crawler $li): string => trim((string) preg_replace('/\s+/', ' ', $li->text())));
    }

    private function persistPlayer(string $prefix): UserEntity
    {
        $player = new UserEntity();
        $player->username = $prefix . '-' . bin2hex(random_bytes(3));
        $this->entityManager->persist($player);

        return $player;
    }

    /**
     * A team of teamleader1 with one match, so the flow stays on this page.
     *
     * @param list<UserEntity> $members
     * @param list<UserEntity> $invited
     *
     * @return array{Crawler, TeamEntity}
     */
    private function deactivatePage(array $members = [], array $invited = [], int $matches = 1): array
    {
        $leader = $this->persona('teamleader1');
        $team = new TeamEntity($leader);
        $team->name = 'Night Shift ' . bin2hex(random_bytes(3));
        foreach ([$leader, ...$members] as $member) {
            $team->members->add($member);
            $member->team = $team;
        }
        $this->entityManager->persist($team);

        for ($i = 0; $i < $matches; ++$i) {
            $match = new MatchEntity($this->persona('referee1'));
            $result = new MatchResultEntity();
            $result->team = $team;
            $match->addResult($result);
            $this->entityManager->persist($match);
        }
        foreach ($invited as $player) {
            $invitation = new TeamInvitationEntity();
            $invitation->team = $team;
            $invitation->inviter = $leader;
            $invitation->invitedUser = $player;
            $this->entityManager->persist($invitation);
        }
        $this->entityManager->flush();

        $this->client->request('GET', '/login/test/teamleader1');
        $crawler = $this->client->request('GET', sprintf('/teams/%d/deactivate', $team->id));
        self::assertResponseIsSuccessful();

        return [$crawler, $team];
    }

    private function persona(string $username): UserEntity
    {
        $user = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => $username]);
        self::assertNotNull($user, sprintf('Fixture persona "%s".', $username));

        return $user;
    }
}
