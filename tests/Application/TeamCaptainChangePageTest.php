<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Repository\MessageRecipientRepository;
use App\Repository\TeamRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Handing the captaincy to another member on the team edit page: a captain
 * cannot leave their team, so this is how they step down (legacy bz-owl: "set
 * someone else in charge of leadership first"). A team must always keep a
 * captain from its own roster, and the new captain is told about it.
 */
final class TeamCaptainChangePageTest extends WebTestCase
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

    public function testCaptainHandsCaptaincyToMemberAndMemberIsNotified(): void
    {
        $captain = $this->fixturePersona('teamleader1');
        $member = $this->fixturePersona('player2');
        $team = $this->persistTeam($captain, $member);
        $recipientRepository = static::getContainer()->get(MessageRecipientRepository::class);
        $memberUnreadBefore = $recipientRepository->countUnreadInbox($member);
        $captainUnreadBefore = $recipientRepository->countUnreadInbox($captain);

        $this->logInAsFixturePersona('teamleader1');

        $crawler = $this->client->request('GET', $this->editPath($team));
        self::assertResponseIsSuccessful();
        self::assertSame('Captain', trim($crawler->filter('label[for="team_edit_owner"]')->text()));

        $form = $crawler->selectButton('Save Changes')->form();
        $form['team_edit[owner]']->select((string) $member->id);
        $this->client->submit($form);

        self::assertResponseRedirects(sprintf('/teams/%d/show', $team->id));
        self::assertSame($member->id, $this->reloadTeam($team)->owner?->id);
        self::assertSame($team->id, $this->reload($captain)->team?->id, 'The previous captain stays on the team');
        self::assertSame($memberUnreadBefore + 1, $recipientRepository->countUnreadInbox($this->reload($member)));
        self::assertSame(
            $captainUnreadBefore,
            $recipientRepository->countUnreadInbox($this->reload($captain)),
            'The previous captain made the change and needs no message about it',
        );

        // no longer captain, the previous captain can leave the team now
        $crawler = $this->client->request('GET', sprintf('/teams/%d/actions', $team->id));
        self::assertCount(1, $crawler->filter(sprintf('a[href="/teams/%d/leave"]', $team->id)));
    }

    /**
     * Regression: the owner select had an empty placeholder and no NotNull
     * constraint, so saving it empty left the team without a captain.
     */
    public function testCaptainCannotBeCleared(): void
    {
        $captain = $this->fixturePersona('teamleader1');
        $member = $this->fixturePersona('player2');
        $team = $this->persistTeam($captain, $member);

        $this->logInAsFixturePersona('teamleader1');

        $this->submitEditFormWithOwner($team, '');

        self::assertResponseStatusCodeSame(422);
        self::assertSame($captain->id, $this->reloadTeam($team)->owner?->id);
    }

    public function testOnlyMembersCanBeMadeCaptain(): void
    {
        $captain = $this->fixturePersona('teamleader1');
        $member = $this->fixturePersona('player2');
        $outsider = $this->fixturePersona('player1');
        $team = $this->persistTeam($captain, $member);

        $this->logInAsFixturePersona('teamleader1');

        $this->submitEditFormWithOwner($team, (string) $outsider->id);

        self::assertResponseStatusCodeSame(422);
        self::assertSame($captain->id, $this->reloadTeam($team)->owner?->id);
    }

    /**
     * Regression: an empty description textarea submits null into the
     * non-nullable TeamEntity::$rawDescription and the save crashed with a
     * 500, so a team without a description could not hand over its captaincy.
     */
    public function testTeamWithoutDescriptionCanBeSaved(): void
    {
        $captain = $this->fixturePersona('teamleader1');
        $team = $this->persistTeam($captain);
        self::assertSame('', $team->rawDescription);

        $this->logInAsFixturePersona('teamleader1');

        $this->submitEditFormWithOwner($team, (string) $captain->id);

        self::assertResponseRedirects(sprintf('/teams/%d/show', $team->id));
        self::assertSame('', $this->reloadTeam($team)->rawDescription);
    }

    public function testSavingWithoutChangingCaptainSendsNoMessage(): void
    {
        $captain = $this->fixturePersona('teamleader1');
        $member = $this->fixturePersona('player2');
        $team = $this->persistTeam($captain, $member);
        $recipientRepository = static::getContainer()->get(MessageRecipientRepository::class);
        $memberUnreadBefore = $recipientRepository->countUnreadInbox($member);

        $this->logInAsFixturePersona('teamleader1');

        $this->submitEditFormWithOwner($team, (string) $captain->id);

        self::assertResponseRedirects(sprintf('/teams/%d/show', $team->id));
        self::assertSame($captain->id, $this->reloadTeam($team)->owner?->id);
        self::assertSame($memberUnreadBefore, $recipientRepository->countUnreadInbox($this->reload($member)));
    }

    private function submitEditFormWithOwner(TeamEntity $team, string $ownerId): void
    {
        $crawler = $this->client->request('GET', $this->editPath($team));
        self::assertResponseIsSuccessful();

        // a crafted request can post any value, not only the rendered choices
        $form = $crawler->selectButton('Save Changes')->form();
        $form->disableValidation();
        $form['team_edit[owner]']->setValue($ownerId);
        $this->client->submit($form);
    }

    private function persistTeam(UserEntity $captain, UserEntity ...$members): TeamEntity
    {
        $team = new TeamEntity($captain);
        $team->name = 'captain-test-' . bin2hex(random_bytes(6));
        foreach ([$captain, ...$members] as $user) {
            $user->team = $team;
            $team->members->add($user);
        }

        $this->entityManager->persist($team);
        $this->entityManager->flush();

        return $team;
    }

    private function editPath(TeamEntity $team): string
    {
        return sprintf('/teams/%d/edit', $team->id);
    }

    private function reload(UserEntity $user): UserEntity
    {
        $fresh = static::getContainer()->get(UserRepository::class)->find($user->id);
        self::assertNotNull($fresh);

        return $fresh;
    }

    /**
     * Refreshes from the database: an invalid submission may have mapped the
     * posted value onto the managed entity without flushing it.
     */
    private function reloadTeam(TeamEntity $team): TeamEntity
    {
        $fresh = static::getContainer()->get(TeamRepository::class)->find($team->id);
        self::assertNotNull($fresh);
        $this->entityManager->refresh($fresh);

        return $fresh;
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
