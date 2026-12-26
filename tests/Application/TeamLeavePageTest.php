<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Leaving a team (route app_team_leave). A deactivated team is the way out
 * for a player who is still on one: its page answers "not found", so Cancel
 * leads home instead.
 */
final class TeamLeavePageTest extends WebTestCase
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

    public function testMemberLeavesADeactivatedTeam(): void
    {
        $player = $this->persistUser();
        $team = $this->persistTeam($player);
        $team->owner = null;
        $team->isDeactivated = true;
        $this->entityManager->flush();
        $this->logInAs($player->username);

        $crawler = $this->client->request('GET', sprintf('/teams/%d/leave', $team->id));

        self::assertResponseIsSuccessful();
        self::assertSame('/', $crawler->filter('.form-actions a')->attr('href'), 'Cancel leads home, the team page answers "not found"');

        $this->client->submit($crawler->selectButton('Leave team')->form());

        self::assertResponseRedirects('/teams');
        $fresh = static::getContainer()->get(UserRepository::class)->find($player->id);
        self::assertNull($fresh?->team, 'the player is teamless and can join or create a team');
    }

    public function testCancelLeadsBackToTheTeamPageOfAnActiveTeam(): void
    {
        $captain = $this->persistUser();
        $player = $this->persistUser();
        $team = $this->persistTeam($captain, $player);
        $this->logInAs($player->username);

        $crawler = $this->client->request('GET', sprintf('/teams/%d/leave', $team->id));

        self::assertResponseIsSuccessful();
        self::assertSame(sprintf('/teams/%d/show', $team->id), $crawler->filter('.form-actions a')->attr('href'));
    }

    private function persistUser(): UserEntity
    {
        $user = new UserEntity();
        $user->username = 'team-leave-' . bin2hex(random_bytes(4));
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }

    private function persistTeam(UserEntity $captain, UserEntity ...$members): TeamEntity
    {
        $team = new TeamEntity($captain);
        $team->name = 'team-leave-' . bin2hex(random_bytes(6));
        foreach ([$captain, ...$members] as $user) {
            $user->team = $team;
            $team->members->add($user);
        }
        $this->entityManager->persist($team);
        $this->entityManager->flush();

        return $team;
    }

    private function logInAs(string $username): void
    {
        $this->client->request('GET', '/login/test/' . $username);
        self::assertResponseRedirects('/');
        $this->client->followRedirect();
    }
}
