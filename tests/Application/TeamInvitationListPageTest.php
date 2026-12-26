<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\MatchEntity;
use App\Entity\MatchResultEntity;
use App\Entity\TeamEntity;
use App\Entity\TeamInvitationEntity;
use App\Entity\UserEntity;
use App\Enum\InvitationStatusEnum;
use App\Repository\TeamInvitationRepository;
use App\Repository\UserRepository;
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
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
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
        self::assertSame('Teams / Invitations', implode(' / ', $crawler->filter('nav.breadcrumb li')->each(static fn($item): string => trim($item->text()))));
        self::assertSelectorTextSame('h1', 'Team invitations');
        self::assertSelectorTextSame('section.page-section > .section-head > h2', 'Received invitations');
        self::assertCount(0, $crawler->filter('.card .table-wrapper'), 'no frame within a frame');
        self::assertSame([$team->name], $crawler->filter('table tbody tr th[scope="row"] > a')->each(
            static fn($link): string => trim($link->text()),
        ));
    }

    public function testTheOverviewHasNoButtons(): void
    {
        // Answering happens on the team page, with its way off the own team.
        $player = $this->persistUser();
        $this->persistInvitation($this->persistTeam(), $player);
        $this->logInAs($player->username);

        $crawler = $this->client->request('GET', '/teams/invitations');

        self::assertCount(0, $crawler->filter('main form, main button'));
        self::assertSelectorTextSame('main .section-lede', 'To accept or decline, open the team.');
        self::assertSame(
            ['Team', 'Invited by', 'Sent', 'Expires'],
            $crawler->filter('table thead th')->each(static fn($th): string => $th->text()),
        );
    }

    public function testEachTeamLeadsToItsInvitation(): void
    {
        $player = $this->persistUser();
        $team = $this->persistTeam();
        $this->persistInvitation($team, $player);
        $this->logInAs($player->username);

        $crawler = $this->client->request('GET', '/teams/invitations');

        self::assertSame(
            sprintf('/teams/%d/show#invitation', $team->id),
            $crawler->filter('table tbody th[scope="row"] > a')->attr('href'),
        );
    }

    public function testPhonesSeeInviterAndExpiryUnderTheTeam(): void
    {
        $player = $this->persistUser();
        $team = $this->persistTeam();
        $this->persistInvitation($team, $player);
        $this->logInAs($player->username);

        $crawler = $this->client->request('GET', '/teams/invitations');

        $meta = $crawler->filter('table tbody th .row-meta');
        self::assertStringStartsWith('invited by ' . $team->owner->username . ' · expires ', $meta->text());
        self::assertCount(1, $meta->filter('.nobr time'));
        self::assertCount(3, $crawler->filter('table tbody td.col-wide'));
    }

    public function testNoSentInvitations(): void
    {
        // A captain sees what the team sent on the team page.
        $team = $this->persistTeam();
        $team->owner->team = $team;
        $this->persistInvitation($team, $this->persistUser());
        $this->logInAs($team->owner->username);

        $this->client->request('GET', '/teams/invitations');

        self::assertSelectorNotExists('main table');
        self::assertSelectorTextNotContains('main', 'Sent Invitations');
    }

    public function testSaysSoWithoutPendingInvitations(): void
    {
        $player = $this->persistUser();
        $this->logInAs($player->username);

        $this->client->request('GET', '/teams/invitations');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('.page-section > .section-lede', 'You have no pending team invitations.');
    }

    /**
     * Deactivating a team withdraws its open invitations: the invited player
     * no longer sees one and so cannot accept it. An older revoked invitation
     * to the same player must not get in the way.
     */
    public function testDeactivatingTheTeamWithdrawsItsOpenInvitations(): void
    {
        $captain = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => 'teamleader1']);
        self::assertNotNull($captain, 'The test database must contain the fixture persona "teamleader1" (DefaultUsersStory).');
        $team = new TeamEntity($captain);
        $team->name = 'invitation-list-' . bin2hex(random_bytes(6));
        $this->entityManager->persist($team);
        $this->persistMatchFor($team);
        $player = $this->persistUser();
        $revoked = $this->persistInvitation($team, $player);
        $revoked->status = InvitationStatusEnum::REVOKED;
        $this->entityManager->flush();
        $open = $this->persistInvitation($team, $player);
        $openId = $open->id;
        $revokedId = $revoked->id;

        $this->logInAs('teamleader1');
        $crawler = $this->client->request('GET', sprintf('/teams/%d/deactivate', $team->id));
        self::assertResponseIsSuccessful();
        $this->client->submit($crawler->selectButton(sprintf('Deactivate %s', $team->name))->form());
        self::assertResponseRedirects('/teams');

        $this->logInAs($player->username);
        $this->client->request('GET', '/teams/invitations');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('.page-section > .section-lede', 'You have no pending team invitations.');
        $invitations = static::getContainer()->get(TeamInvitationRepository::class);
        self::assertNull($invitations->find($openId), 'the open invitation is gone');
        self::assertNotNull($invitations->find($revokedId), 'an answered invitation stays');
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

    private function persistInvitation(TeamEntity $team, UserEntity $invitedUser): TeamInvitationEntity
    {
        $invitation = new TeamInvitationEntity();
        $invitation->team = $team;
        $invitation->inviter = $team->owner;
        $invitation->invitedUser = $invitedUser;
        $this->entityManager->persist($invitation);
        $this->entityManager->flush();

        return $invitation;
    }

    /**
     * One result row is enough for the team to have matches, so it is
     * deactivated rather than deleted.
     */
    private function persistMatchFor(TeamEntity $team): void
    {
        $match = new MatchEntity($this->entityManager->getRepository(UserEntity::class)->findOneBy(['username' => 'referee1']));
        $result = new MatchResultEntity();
        $result->team = $team;
        $match->addResult($result);

        $this->entityManager->persist($match);
        $this->entityManager->flush();
    }

    private function logInAs(string $username): void
    {
        $this->client->request('GET', '/login/test/' . $username);
        self::assertResponseRedirects('/');
        $this->client->followRedirect();
    }
}
