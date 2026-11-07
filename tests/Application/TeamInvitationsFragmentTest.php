<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\TeamEntity;
use App\Entity\TeamInvitationEntity;
use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The team's pending invitations (the lazy frame on the team page) name the
 * team an invited player is on, since anyone may be invited
 * (design/daylight page team-captain).
 */
final class TeamInvitationsFragmentTest extends WebTestCase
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

    public function testAPendingInvitationNamesTheTeamOfTheInvitedPlayer(): void
    {
        $invitation = $this->persistInvitation();
        $otherTeam = $this->persistTeam($this->persistUser());
        $this->join($invitation->invitedUser, $otherTeam);

        $item = $this->itemFor($invitation);

        self::assertSame('on ' . $otherTeam->name, $item->filter('.team-invitations__team')->text());
        self::assertSame($otherTeam->name, $item->filter('.team-invitations__team .nobr')->text());
    }

    public function testAPlayerOnNoTeamHasNoTeamLine(): void
    {
        $invitation = $this->persistInvitation();

        self::assertCount(0, $this->itemFor($invitation)->filter('.team-invitations__team'));
    }

    public function testADeactivatedTeamCountsAsNoTeam(): void
    {
        $invitation = $this->persistInvitation();
        $otherTeam = $this->persistTeam($this->persistUser());
        $this->join($invitation->invitedUser, $otherTeam);
        $otherTeam->isDeactivated = true;
        $this->entityManager->flush();

        self::assertCount(0, $this->itemFor($invitation)->filter('.team-invitations__team'));
    }

    public function testTheTeamNameIsEscaped(): void
    {
        $invitation = $this->persistInvitation();
        $otherTeam = $this->persistTeam($this->persistUser());
        $otherTeam->name = 'A&B <i>x</i> ' . bin2hex(random_bytes(3));
        $this->join($invitation->invitedUser, $otherTeam);

        $this->itemFor($invitation);

        self::assertStringNotContainsString('<i>x</i>', (string) $this->client->getResponse()->getContent());
    }

    private function itemFor(TeamInvitationEntity $invitation): Crawler
    {
        $captain = $invitation->inviter;
        // A real login gets it from the group mapping in config/services.yaml.
        $captain->setPermissions([PermissionEnum::TEAM_VIEW->value]);
        $this->entityManager->flush();
        $this->client->request('GET', '/login/test/' . $captain->username);
        self::assertResponseRedirects('/');

        $crawler = $this->client->request('GET', sprintf('/teams/%d/invitations', $invitation->team->id));
        self::assertResponseIsSuccessful();
        $item = $crawler->filter('.team-invitations__item');
        self::assertCount(1, $item);

        return $item;
    }

    private function join(UserEntity $player, TeamEntity $team): void
    {
        $player->team = $team;
        $team->members->add($player);
        $this->entityManager->flush();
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
        $team->name = 'fragment-' . bin2hex(random_bytes(4));
        $team->members->add($captain);
        $captain->team = $team;
        $this->entityManager->persist($team);
        $this->entityManager->flush();

        return $team;
    }

    private function persistUser(): UserEntity
    {
        $user = new UserEntity();
        $user->username = 'fragment-' . bin2hex(random_bytes(4));
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }
}
