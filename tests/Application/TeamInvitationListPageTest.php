<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\TeamEntity;
use App\Entity\TeamInvitationEntity;
use App\Entity\UserEntity;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The invitation list (route app_team_invitation_list) shows every logged-in
 * player the invitations waiting for them.
 */
final class TeamInvitationListPageTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        // One kernel (and DBAL connection) across requests: the entities
        // created below live only inside the transaction rolled back on teardown.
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

    public function testListsReceivedInvitations(): void
    {
        $player = $this->persistUser();
        $team = $this->persistTeam();
        $this->persistInvitation($team, $player);
        $this->logInAs($player->username);

        $crawler = $this->client->request('GET', '/teams/invitations');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h2.card__title', 'Received Invitations');
        self::assertSame([$team->name], $crawler->filter('table tbody tr td:first-child a')->each(
            static fn($link): string => trim($link->text()),
        ));
    }

    public function testSaysSoWithoutPendingInvitations(): void
    {
        $player = $this->persistUser();
        $this->logInAs($player->username);

        $this->client->request('GET', '/teams/invitations');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.card__body', 'You have no pending team invitations.');
    }

    private function persistUser(): UserEntity
    {
        $user = new UserEntity();
        $user->username = 'invitation-list-' . bin2hex(random_bytes(4));
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }

    private function persistTeam(): TeamEntity
    {
        $team = new TeamEntity($this->persistUser());
        $team->name = 'invitation-list-' . bin2hex(random_bytes(6));
        $this->entityManager->persist($team);
        $this->entityManager->flush();

        return $team;
    }

    private function persistInvitation(TeamEntity $team, UserEntity $invitedUser): void
    {
        $invitation = new TeamInvitationEntity();
        $invitation->team = $team;
        $invitation->inviter = $team->owner;
        $invitation->invitedUser = $invitedUser;
        $this->entityManager->persist($invitation);
        $this->entityManager->flush();
    }

    private function logInAs(string $username): void
    {
        $this->client->request('GET', '/login/test/' . $username);
        self::assertResponseRedirects('/');
        $this->client->followRedirect();
    }
}
