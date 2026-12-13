<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\MatchEntity;
use App\Entity\MatchResultEntity;
use App\Entity\MessageEntity;
use App\Entity\MessageRecipientEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Enum\MessageFolderEnum;
use App\Enum\UserStatusEnum;
use App\Repository\MatchParticipationRepository;
use App\Repository\UserRepository;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * "Delete player" keeps the account with the status DELETED: the matches,
 * ratings, and messages of others depend on it (docs/domain/users.md).
 */
final class UserDeletePageTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        // One kernel across requests: the entities created below live only
        // inside the transaction rolled back on teardown.
        $this->client->disableReboot();
        $this->entityManager = static::getContainer()->get('doctrine')->getManager();
        // SQLite enforces foreign keys only when asked, and only outside a
        // transaction. The league's MySQL always does.
        $connection = $this->entityManager->getConnection();
        if ($connection->getDatabasePlatform() instanceof SQLitePlatform) {
            $connection->executeStatement('PRAGMA foreign_keys = ON');
        }
        $this->entityManager->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
    }

    public function testDeletingAPlayerKeepsTheirMatchesAndMessages(): void
    {
        $player = $this->persistPlayer();
        $team = $this->persistTeam($this->persistPlayer(), $player);
        $this->persistMatch($team, $player);
        $message = $this->persistMessageFrom($player);
        $this->logInAs('admin1');

        $this->deletePlayer($player);

        self::assertResponseRedirects('/users');
        $this->entityManager->clear();
        $deleted = static::getContainer()->get(UserRepository::class)->find($player->id);
        self::assertSame(UserStatusEnum::DELETED, $deleted?->status);
        self::assertNull($deleted->team, 'a deleted player is on no team');
        self::assertSame(1, static::getContainer()->get(MatchParticipationRepository::class)->countParticipations($player->id));
        self::assertSame($player->id, $this->entityManager->find(MessageEntity::class, $message->id)?->sender?->id);
    }

    private function deletePlayer(UserEntity $player): void
    {
        $crawler = $this->client->request('GET', sprintf('/users/%d/delete', $player->id));
        self::assertResponseIsSuccessful();
        $this->client->submit($crawler->selectButton('Delete player')->form());
    }

    private function persistPlayer(): UserEntity
    {
        $player = new UserEntity();
        $player->username = 'user-delete-' . bin2hex(random_bytes(4));
        $this->entityManager->persist($player);
        $this->entityManager->flush();

        return $player;
    }

    private function persistTeam(UserEntity $captain, UserEntity ...$members): TeamEntity
    {
        $team = new TeamEntity($captain);
        $team->name = 'user-delete-' . bin2hex(random_bytes(6));
        foreach ([$captain, ...$members] as $member) {
            $member->team = $team;
            $team->members->add($member);
        }
        $this->entityManager->persist($team);
        $this->entityManager->flush();

        return $team;
    }

    /** A match the player entered and played in. */
    private function persistMatch(TeamEntity $team, UserEntity $player): void
    {
        $match = new MatchEntity($player);
        $result = new MatchResultEntity();
        $result->team = $team;
        $result->addParticipant($player);
        $match->addResult($result);
        $this->entityManager->persist($match);
        $this->entityManager->flush();
    }

    private function persistMessageFrom(UserEntity $sender): MessageEntity
    {
        $message = new MessageEntity();
        $message->sender = $sender;
        $message->subject = 'User delete page test';
        $message->content = 'Stays after the sender is gone.';
        $copy = new MessageRecipientEntity();
        $copy->user = $sender;
        $copy->folder = MessageFolderEnum::OUTBOX;
        $message->addRecipient($copy);
        $this->entityManager->persist($message);
        $this->entityManager->flush();

        return $message;
    }

    private function logInAs(string $username): void
    {
        $this->client->request('GET', '/login/test/' . $username);
        self::assertResponseRedirects('/');
    }
}
