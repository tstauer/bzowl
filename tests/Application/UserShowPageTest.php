<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use App\Enum\UserStatusEnum;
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
