<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Repository\MessageRecipientRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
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
        $this->entityManager = static::getContainer()->get('doctrine')->getManager();
        $this->entityManager->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
    }

    public function testCaptainSeesRemoveActionOnMemberRowsOnly(): void
    {
        $captain = $this->fixturePersona('teamleader1');
        $member = $this->fixturePersona('player2');
        $team = $this->persistTeam($captain, $member);

        $this->logInAsFixturePersona('teamleader1');

        $crawler = $this->client->request('GET', sprintf('/teams/%d/show', $team->id));

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter(sprintf('a[href="%s"]', $this->removePath($team, $member))));
        self::assertCount(0, $crawler->filter(sprintf('a[href="%s"]', $this->removePath($team, $captain))));
    }

    /**
     * The roster is a table of callsign, country, rating, and last login,
     * the same for every viewer. The Remove column is there but hidden; the
     * actions frame says whether this viewer may use it
     * (team_viewer_controller.js). Each remove button names its member for
     * screen readers.
     */
    public function testRosterIsATableWithNamedRemoveActions(): void
    {
        $captain = $this->fixturePersona('teamleader1');
        $member = $this->fixturePersona('player2');
        $team = $this->persistTeam($captain, $member);

        $this->logInAsFixturePersona('teamleader1');

        $crawler = $this->client->request('GET', sprintf('/teams/%d/show', $team->id));

        self::assertResponseIsSuccessful();
        $roster = $crawler->filter('table.roster');
        self::assertCount(1, $roster);
        self::assertSame(
            ['Callsign', 'Country', 'Rating', 'Last Login', 'Actions'],
            $roster->filter('thead th')->each(static fn($th): string => trim($th->text())),
        );
        self::assertNotNull($roster->filter('thead th.roster__action')->attr('hidden'), 'hidden until the actions frame allows it');
        foreach ($roster->filter('tbody tr') as $row) {
            self::assertSame(4, $row->getElementsByTagName('td')->length, 'every row has one cell per column besides the name');
        }
        $captainRow = $roster->filter('tbody tr')->reduce(static fn($row): bool => str_contains($row->text(), 'teamleader1'));
        self::assertStringContainsString('Captain', $captainRow->text());
        self::assertSame('', $captainRow->filter('td')->last()->html(), 'the captain has no action, the cell stays empty');
        $removeLink = $roster->filter(sprintf('a[href="%s"]', $this->removePath($team, $member)));
        self::assertSame('Remove player2 from team', $removeLink->attr('aria-label'));
        self::assertSame('Remove from team', trim($removeLink->text()));

        $actions = $this->client->request('GET', sprintf('/teams/%d/actions', $team->id));
        self::assertResponseIsSuccessful();
        self::assertSame('1', $actions->filter('[data-team-can-remove]')->attr('data-team-can-remove'));
    }

    public function testRosterHasNoActionsColumnForPlainMembers(): void
    {
        $captain = $this->fixturePersona('teamleader1');
        $member = $this->fixturePersona('player2');
        $team = $this->persistTeam($captain, $member);

        $this->logInAsFixturePersona('player2');

        $actions = $this->client->request('GET', sprintf('/teams/%d/actions', $team->id));

        self::assertResponseIsSuccessful();
        self::assertSame('0', $actions->filter('[data-team-can-remove]')->attr('data-team-can-remove'));
    }

    public function testRosterHasNoActionsColumnWithoutRemovableMembers(): void
    {
        $team = $this->persistTeam($this->fixturePersona('teamleader1'));

        $this->logInAsFixturePersona('teamleader1');

        $actions = $this->client->request('GET', sprintf('/teams/%d/actions', $team->id));

        self::assertResponseIsSuccessful();
        self::assertSame('0', $actions->filter('[data-team-can-remove]')->attr('data-team-can-remove'));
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
        $cancelLink = $crawler->filter('.form-actions a.btn--secondary');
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

        $actions = $this->client->request('GET', sprintf('/teams/%d/actions', $team->id));
        self::assertResponseIsSuccessful();
        self::assertSame('0', $actions->filter('[data-team-can-remove]')->attr('data-team-can-remove'));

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
