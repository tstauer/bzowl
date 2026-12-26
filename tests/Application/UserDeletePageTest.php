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
use App\Integration\BZFlag\Bzbb\BzbbAuthenticator;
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
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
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
        $deleted = $this->reload($player);
        self::assertSame(UserStatusEnum::DELETED, $deleted->status);
        self::assertNull($deleted->team, 'a deleted player is on no team');
        self::assertSame(1, static::getContainer()->get(MatchParticipationRepository::class)->countParticipations($player->id));
        self::assertSame($player->id, $this->entityManager->find(MessageEntity::class, $message->id)?->sender?->id);
    }

    public function testThePageSaysThatALoginBringsTheAccountBack(): void
    {
        $player = $this->persistPlayer();
        $this->logInAs('admin1');

        $this->client->request('GET', sprintf('/users/%d/delete', $player->id));

        self::assertSelectorTextContains('.confirm', 'When they log in again, the account is back, without a team.');
        self::assertSelectorTextContains('.confirm', 'To keep a player out, an admin disables the login instead.');
    }

    public function testTheCaptainOfAnActiveTeamCannotBeDeleted(): void
    {
        // An active team always has a captain (docs/domain/teams.md).
        $captain = $this->persistPlayer();
        $team = $this->persistTeam($captain, $this->persistPlayer());
        $this->logInAs('admin1');

        $crawler = $this->client->request('GET', sprintf('/users/%d/delete', $captain->id));

        self::assertResponseIsSuccessful();
        self::assertSame(
            sprintf('%s is the captain of %s. Make another member captain first, or deactivate the team.', $captain->username, $team->name),
            $crawler->filter('.confirm__question')->text(),
        );
        self::assertSame(sprintf('/teams/%d/show', $team->id), $crawler->filter('.confirm__question a')->attr('href'));
        self::assertCount(0, $crawler->filter('main button[type="submit"]'));
        self::assertSame(sprintf('/users/%d/show', $captain->id), $crawler->filter('a.btn--quiet')->attr('href'));

        // Became captain after the page with the button was loaded.
        $this->client->request('POST', sprintf('/users/%d/delete', $captain->id));

        self::assertResponseStatusCodeSame(422);
        self::assertSame(UserStatusEnum::ACTIVE, $this->reload($captain)->status);
    }

    /**
     * Verified players may delete their own account. Their profile form once
     * offered "Deleted" as the only status, so saving the form deleted them.
     */
    public function testSavingTheOwnProfileNeverDeletesTheAccount(): void
    {
        $player = $this->persistPlayer();
        $authenticator = static::getContainer()->get(BzbbAuthenticator::class);
        $verified = new \ReflectionProperty($authenticator, 'groupConfiguration')->getValue($authenticator)['VERIFIED'];
        $player->setRoles($verified['roles']);
        $player->setPermissions($verified['permissions']);
        $this->entityManager->flush();
        $this->logInAs($player->username);

        $crawler = $this->client->request('GET', sprintf('/users/%d/edit', $player->id));
        self::assertCount(0, $crawler->filter('[name="user_edit[status]"]'));
        $this->client->submit($crawler->filter('form[name="user_edit"]')->form());

        self::assertResponseRedirects(sprintf('/users/%d/show', $player->id));
        self::assertSame(UserStatusEnum::ACTIVE, $this->reload($player)->status);
    }

    public function testTheProfileFormRefusesTheStatusDeleted(): void
    {
        $player = $this->persistPlayer();
        $this->logInAs('admin1');

        $form = $this->client->request('GET', sprintf('/users/%d/edit', $player->id))->filter('form[name="user_edit"]')->form();
        // A hand-made request: the page does not offer it.
        $values = $form->getPhpValues();
        $values['user_edit']['status'] = UserStatusEnum::DELETED->value;
        $this->client->request($form->getMethod(), $form->getUri(), $values, $form->getPhpFiles());

        self::assertResponseStatusCodeSame(422);
        self::assertSame(UserStatusEnum::ACTIVE, $this->reload($player)->status);
    }

    public function testAnAdminEditsADeletedPlayerAndRestoresThem(): void
    {
        $player = $this->persistPlayer();
        $player->status = UserStatusEnum::DELETED;
        $this->entityManager->flush();
        $this->logInAs('admin1');

        $form = $this->client->request('GET', sprintf('/users/%d/edit', $player->id))->filter('form[name="user_edit"]')->form();
        // Saving something else must not restore the account by accident.
        self::assertSame(UserStatusEnum::DELETED->value, $form['user_edit[status]']->getValue());
        $this->client->submit($form);
        self::assertSame(UserStatusEnum::DELETED, $this->reload($player)->status);

        $this->saveStatus($player, UserStatusEnum::ACTIVE);
        self::assertSame(UserStatusEnum::ACTIVE, $this->reload($player)->status);
    }

    private function saveStatus(UserEntity $player, UserStatusEnum $status): void
    {
        $crawler = $this->client->request('GET', sprintf('/users/%d/edit', $player->id));
        $form = $crawler->filter('form[name="user_edit"]')->form();
        $form['user_edit[status]'] = $status->value;
        $this->client->submit($form);
    }

    /** As the database has it, not as the request left it in memory. */
    private function reload(UserEntity $player): UserEntity
    {
        $this->entityManager->clear();

        return static::getContainer()->get(UserRepository::class)->find($player->id);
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
