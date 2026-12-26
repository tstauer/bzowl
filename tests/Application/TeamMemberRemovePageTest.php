<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Repository\MessageRecipientRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use DOMElement;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Removing a member from a team: the legacy app let captains kick members,
 * the rewrite lost that ability. Only the captain (or an admin) may remove a
 * member, never the captain themselves, and the removed member is told why
 * they are suddenly teamless.
 */
final class TeamMemberRemovePageTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        // One kernel (and DBAL connection) across requests: the entities
        // created below live only inside the transaction rolled back on
        // teardown, so the fixture data other tests discover stays untouched.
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

    /**
     * The team page's roster shows members only: removing takes intent, on the
     * Edit page (design/daylight README "Team: members are removed under Edit only").
     */
    public function testRosterShowsMembersOnly(): void
    {
        $captain = $this->fixturePersona('teamleader1');
        $member = $this->fixturePersona('player2');
        $team = $this->persistTeam($captain, $member);

        $this->logInAsFixturePersona('teamleader1');

        $crawler = $this->client->request('GET', sprintf('/teams/%d/show', $team->id));

        self::assertResponseIsSuccessful();
        $roster = $crawler->filter('table.roster');
        self::assertSame(
            ['Callsign', 'Country', 'Rating', 'Last seen'],
            $roster->filter('thead th')->each(static fn($th): string => trim($th->text())),
        );
        foreach ($roster->filter('tbody tr') as $row) {
            self::assertInstanceOf(DOMElement::class, $row);
            self::assertSame(3, $row->getElementsByTagName('td')->length, 'every row has one cell per column besides the name');
        }
        self::assertCount(0, $crawler->filter(sprintf('a[href="%s"]', $this->removePath($team, $member))));
        $actions = $this->client->request('GET', sprintf('/teams/%d/actions', $team->id));
        self::assertCount(0, $actions->filter('[data-team-can-remove]'));
    }

    /**
     * Roster and members list say "Last seen" with the player list's value,
     * the last visit (design/daylight README "Player page: last seen, time
     * zone, joined, invite").
     */
    public function testRosterAndMembersSayLastSeenFromTheLastVisit(): void
    {
        $captain = $this->fixturePersona('teamleader1');
        $member = $this->fixturePersona('player2');
        $team = $this->persistTeam($captain, $member);
        $seen = new \DateTimeImmutable('+1 minute');
        static::getContainer()->get(\App\Repository\UserPresenceRepository::class)->touch($member, $seen);
        $iso = $seen->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s+00:00');

        $this->logInAsFixturePersona('teamleader1');

        $crawler = $this->client->request('GET', sprintf('/teams/%d/show', $team->id));
        $row = $crawler->filter(sprintf('table.roster tbody tr:has(a[href="/users/%d/show"])', $member->id));
        $time = $row->filter('td time');
        self::assertSame($iso, $time->last()->attr('datetime'));
        self::assertSame('ago', $time->last()->attr('data-when-style-value'));

        $crawler = $this->client->request('GET', sprintf('/teams/%d/edit', $team->id));
        $person = $crawler->filter(sprintf('.members li.person:has(a[href="/users/%d/show"])', $member->id));
        self::assertMatchesRegularExpression('/(^| · )last seen /', trim($person->filter('.person__also')->text()));
        self::assertSame($iso, $person->filter('.person__also time')->attr('datetime'));
    }

    /**
     * The Edit page lists the members, captain first; everyone but the captain
     * has "Remove from team", named for screen readers, leading to the
     * confirmation page.
     */
    public function testEditPageListsMembersWithNamedRemoveActions(): void
    {
        $captain = $this->fixturePersona('teamleader1');
        $member = $this->fixturePersona('player2');
        $team = $this->persistTeam($captain, $member);

        $this->logInAsFixturePersona('teamleader1');

        $crawler = $this->client->request('GET', sprintf('/teams/%d/edit', $team->id));

        self::assertResponseIsSuccessful();
        $section = $crawler->filter('section[aria-labelledby="members-title"]');
        self::assertSame('Members (2)', trim($section->filter('h2#members-title')->text()));
        self::assertSame('Removing a member asks you to confirm on the next page.', trim($section->filter('p.members__note')->text()));
        $people = $section->filter('ul.people > li');
        self::assertCount(2, $people);
        self::assertStringContainsString('teamleader1', $people->eq(0)->text());
        self::assertStringContainsString('Captain', $people->eq(0)->text());
        self::assertCount(0, $people->eq(0)->filter('a.btn'), 'the captain cannot be removed');
        $remove = $people->eq(1)->filter('a.btn');
        self::assertSame($this->removePath($team, $member), $remove->attr('href'));
        self::assertSame('Remove from team', trim($remove->text()));
        self::assertSame('Remove player2 from team', $remove->attr('aria-label'));
    }

    public function testEditPageWithOnlyTheCaptainHasNothingToRemove(): void
    {
        $team = $this->persistTeam($this->fixturePersona('teamleader1'));

        $this->logInAsFixturePersona('teamleader1');

        $crawler = $this->client->request('GET', sprintf('/teams/%d/edit', $team->id));

        self::assertSame('Members (1)', trim($crawler->filter('h2#members-title')->text()));
        self::assertCount(0, $crawler->filter('section[aria-labelledby="members-title"] a.btn'));
        self::assertCount(0, $crawler->filter('p.members__note'), 'nobody to remove, nothing to confirm');
    }

    public function testCaptainRemovesMemberAndMemberIsNotified(): void
    {
        $captain = $this->fixturePersona('teamleader1');
        $member = $this->fixturePersona('player2');
        $team = $this->persistTeam($captain, $member);
        $recipientRepository = static::getContainer()->get(MessageRecipientRepository::class);
        $unreadBefore = $recipientRepository->countUnreadInbox($member);

        $this->logInAsFixturePersona('teamleader1');

        $crawler = $this->client->request('GET', $this->removePath($team, $member));
        self::assertResponseIsSuccessful();
        $cancelLink = $crawler->filter('.form-actions a.btn--quiet');
        self::assertSame(sprintf('/teams/%d/show', $team->id), $cancelLink->attr('href'));

        $this->client->submit($crawler->selectButton('Remove from team')->form());

        // The hint tells the team page's notice who was removed (TeamMemberRemovedNoticeTest).
        self::assertResponseRedirects(sprintf('/teams/%d/show?removed=%d', $team->id, $member->id));
        $removed = $this->reload($member);
        self::assertNull($removed->team);
        self::assertSame($unreadBefore + 1, $recipientRepository->countUnreadInbox($removed));
        self::assertSame($team->id, $this->reload($captain)->team?->id, 'The captain stays on the team');
    }

    public function testPlainMemberCannotRemoveOtherMembers(): void
    {
        $captain = $this->fixturePersona('teamleader1');
        $member = $this->fixturePersona('player2');
        $otherMember = $this->fixturePersona('player1');
        $team = $this->persistTeam($captain, $member, $otherMember);

        $this->logInAsFixturePersona('player1');

        $this->client->request('GET', $this->removePath($team, $member));
        self::assertResponseStatusCodeSame(403);
        self::assertSame($team->id, $this->reload($member)->team?->id);
    }

    public function testCaptainCannotBeRemoved(): void
    {
        $captain = $this->fixturePersona('teamleader1');
        $team = $this->persistTeam($captain);

        $this->logInAsFixturePersona('teamleader1');

        $this->client->request('GET', $this->removePath($team, $captain));
        self::assertResponseStatusCodeSame(404);
    }

    public function testUserOutsideTheTeamCannotBeRemoved(): void
    {
        $captain = $this->fixturePersona('teamleader1');
        $outsider = $this->fixturePersona('player2');
        $team = $this->persistTeam($captain);

        $this->logInAsFixturePersona('teamleader1');

        $this->client->request('GET', $this->removePath($team, $outsider));
        self::assertResponseStatusCodeSame(404);
    }

    private function persistTeam(UserEntity $captain, UserEntity ...$members): TeamEntity
    {
        $team = new TeamEntity($captain);
        $team->name = 'member-remove-test-' . bin2hex(random_bytes(6));
        foreach ([$captain, ...$members] as $user) {
            $user->team = $team;
            $team->members->add($user);
        }

        $this->entityManager->persist($team);
        $this->entityManager->flush();

        return $team;
    }

    /**
     * Requests reset the entity manager, so entities from before a request
     * are detached; read the current row instead.
     */
    private function reload(UserEntity $user): UserEntity
    {
        $fresh = static::getContainer()->get(UserRepository::class)->find($user->id);
        self::assertNotNull($fresh);

        return $fresh;
    }

    private function removePath(TeamEntity $team, UserEntity $member): string
    {
        return sprintf('/teams/%d/members/%d/remove', $team->id, $member->id);
    }

    private function fixturePersona(string $username): UserEntity
    {
        $user = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => $username]);
        self::assertNotNull($user, sprintf('The test database must contain the fixture persona "%s" (DefaultUsersStory).', $username));

        return $user;
    }

    private function logInAsFixturePersona(string $username): void
    {
        $this->client->request('GET', '/login/test/' . $username);
        self::assertResponseRedirects('/');
        $this->client->followRedirect();
    }
}
