<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\TeamEntity;
use App\Entity\TeamInvitationEntity;
use App\Entity\UserEntity;
use App\Enum\InvitationStatusEnum;
use App\Enum\PermissionEnum;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Accept and Decline ask first, on their own page, as deactivating a team
 * does (the user, 2026-11-06). Both run at once, not in the worker, so the
 * team page the player lands on already shows the result.
 */
final class TeamInvitationAnswerPageTest extends WebTestCase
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

    public function testAcceptAsksFirstAndJoinsOnlyAfterConfirming(): void
    {
        $invitation = $this->persistInvitation();
        $this->logInAs($invitation->invitedUser);

        $crawler = $this->client->request('GET', sprintf('/teams/invitations/%d/accept', $invitation->id));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', sprintf('Accept the invitation from %s?', $invitation->team->name));
        self::assertStringStartsWith('Accept invitation', $crawler->filter('title')->text());
        self::assertNull($this->freshUser($invitation->invitedUser)->team);

        $teamId = $invitation->team->id;
        $this->client->submit($crawler->selectButton('Accept invitation')->form());

        self::assertResponseRedirects(sprintf('/teams/%d/show', $teamId));
        self::assertSame($teamId, $this->freshUser($invitation->invitedUser)->team?->id);
    }

    public function testDeclineAsksFirst(): void
    {
        $invitation = $this->persistInvitation();
        $this->logInAs($invitation->invitedUser);

        $crawler = $this->client->request('GET', sprintf('/teams/invitations/%d/decline', $invitation->id));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', sprintf('Decline the invitation from %s?', $invitation->team->name));
        self::assertSame(InvitationStatusEnum::PENDING, $this->freshInvitation($invitation)->status);

        $this->client->submit($crawler->selectButton('Decline invitation')->form());

        self::assertResponseRedirects(sprintf('/teams/%d/show', $invitation->team->id));
        self::assertSame(InvitationStatusEnum::DECLINED, $this->freshInvitation($invitation)->status);
    }

    /** As every page that asks first (FormPagesLayoutTest): the question heads the page, the form stands in a narrow column. */
    public function testThePagesLookLikeTheOthersThatAskFirst(): void
    {
        $invitation = $this->persistInvitation();
        $this->logInAs($invitation->invitedUser);

        foreach (['accept', 'decline'] as $action) {
            $crawler = $this->client->request('GET', sprintf('/teams/invitations/%d/%s', $invitation->id, $action));

            self::assertCount(1, $crawler->filter('header.page-header > h1'), $action);
            self::assertCount(0, $crawler->filter('.card h1'), $action);
            self::assertSame('What happens', $crawler->filter('.confirm > section.card > .card__body > h2')->text(), $action);
        }
    }

    public function testWhatHappensOnAccept(): void
    {
        $invitation = $this->persistInvitation();
        $this->logInAs($invitation->invitedUser);

        $crawler = $this->client->request('GET', sprintf('/teams/invitations/%d/accept', $invitation->id));

        self::assertSame(
            [
                sprintf('You become a member of %s; your name appears in its roster.', $invitation->team->name),
                'You can leave the team at any time.',
            ],
            $crawler->filter('.confirm__list li')->each(static fn($li): string => $li->text()),
        );
    }

    public function testWhatHappensOnDecline(): void
    {
        $invitation = $this->persistInvitation();
        $this->logInAs($invitation->invitedUser);

        $crawler = $this->client->request('GET', sprintf('/teams/invitations/%d/decline', $invitation->id));

        $lines = $crawler->filter('.confirm__list li')->each(static fn($li): string => $li->text());
        self::assertContains(sprintf('%s gets a message that you declined.', $invitation->inviter->username), $lines);
    }

    public function testCancelLeadsBackToTheTeam(): void
    {
        $invitation = $this->persistInvitation();
        $this->logInAs($invitation->invitedUser);

        foreach (['accept', 'decline'] as $action) {
            $crawler = $this->client->request('GET', sprintf('/teams/invitations/%d/%s', $invitation->id, $action));

            self::assertSame(sprintf('/teams/%d/show', $invitation->team->id), $crawler->selectLink('Cancel')->attr('href'), $action);
        }
    }

    public function testAnOldLinkLeadsToTheReasonOnTheTeamPage(): void
    {
        $invitation = $this->persistInvitation();
        $invitation->status = InvitationStatusEnum::REVOKED;
        $this->entityManager->flush();
        $this->logInAs($invitation->invitedUser);

        foreach (['accept', 'decline'] as $action) {
            $this->client->request('GET', sprintf('/teams/invitations/%d/%s', $invitation->id, $action));

            self::assertResponseRedirects(sprintf('/teams/%d/show#invitation', $invitation->team->id), null, $action);
        }
    }

    /** Another player learns nothing from an id: not whether it exists, nor its team. */
    public function testAnotherPlayersInvitationIsNotFound(): void
    {
        $open = $this->persistInvitation();
        $ended = $this->persistInvitation();
        $ended->status = InvitationStatusEnum::DECLINED;
        $this->entityManager->flush();
        $this->logInAs($this->persistUser());

        foreach ([$open, $ended] as $invitation) {
            foreach (['accept', 'decline'] as $action) {
                $this->client->request('GET', sprintf('/teams/invitations/%d/%s', $invitation->id, $action));

                self::assertResponseStatusCodeSame(404, $action . ' ' . $invitation->status->value);
            }
        }
    }

    public function testAcceptOnATeamIsRefused(): void
    {
        $invitation = $this->persistInvitation();
        $ownTeam = $this->persistTeam($this->persistUser());
        $invitation->invitedUser->team = $ownTeam;
        $ownTeam->members->add($invitation->invitedUser);
        $this->entityManager->flush();
        $this->logInAs($invitation->invitedUser);

        $this->client->request('GET', sprintf('/teams/invitations/%d/accept', $invitation->id));

        self::assertResponseStatusCodeSame(403);
    }

    public function testATeamNameIsEscaped(): void
    {
        $invitation = $this->persistInvitation();
        $invitation->team->name = 'A&B <i>x</i> ' . bin2hex(random_bytes(3));
        $this->entityManager->flush();
        $this->logInAs($invitation->invitedUser);

        foreach (['accept', 'decline'] as $action) {
            $this->client->request('GET', sprintf('/teams/invitations/%d/%s', $invitation->id, $action));

            self::assertStringNotContainsString('<i>x</i>', (string) $this->client->getResponse()->getContent(), $action);
        }
    }

    /** Read again: the handler clears the entity manager when it is done. */
    private function freshUser(UserEntity $user): UserEntity
    {
        $this->entityManager->clear();

        return $this->entityManager->find(UserEntity::class, $user->id);
    }

    private function freshInvitation(TeamInvitationEntity $invitation): TeamInvitationEntity
    {
        $this->entityManager->clear();

        return $this->entityManager->find(TeamInvitationEntity::class, $invitation->id);
    }

    private function persistInvitation(): TeamInvitationEntity
    {
        $captain = $this->persistUser();
        $team = $this->persistTeam($captain);

        $invitation = new TeamInvitationEntity();
        $invitation->team = $team;
        $invitation->inviter = $captain;
        $invitation->invitedUser = $this->persistUser();
        $this->entityManager->persist($invitation);
        $this->entityManager->flush();

        return $invitation;
    }

    private function persistTeam(UserEntity $captain): TeamEntity
    {
        $team = new TeamEntity($captain);
        $team->name = 'answer-' . bin2hex(random_bytes(4));
        $team->members->add($captain);
        $captain->team = $team;
        $this->entityManager->persist($team);
        $this->entityManager->flush();

        return $team;
    }

    private function persistUser(): UserEntity
    {
        $user = new UserEntity();
        $user->username = 'answer-' . bin2hex(random_bytes(4));
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }

    private function logInAs(UserEntity $user): void
    {
        // A real login gets it from the group mapping in config/services.yaml.
        $user->setPermissions([PermissionEnum::TEAM_VIEW->value]);
        $this->entityManager->flush();
        $this->client->request('GET', '/login/test/' . $user->username);
        self::assertResponseRedirects('/');
    }
}
