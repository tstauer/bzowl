<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\UserEntity;
use App\Enum\UserStatusEnum;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Deleting or disabling an account also ends the sessions it has open:
 * refusing only the next login would leave the player signed in for days.
 */
final class InactiveAccountSessionTest extends WebTestCase
{
    private const string SIGNED_IN = '#account-menu .account-menu__signed';

    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        // One kernel across requests: the player lives only inside the
        // transaction rolled back on teardown.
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

    #[TestWith([UserStatusEnum::LOGIN_DISABLED])]
    #[TestWith([UserStatusEnum::DELETED])]
    public function testASignedInPlayerIsSignedOutWhenTheStatusChanges(UserStatusEnum $status): void
    {
        $player = new UserEntity();
        $player->username = 'inactive-session-' . bin2hex(random_bytes(4));
        $this->entityManager->persist($player);
        $this->entityManager->flush();
        $this->client->request('GET', '/login/test/' . $player->username);
        $this->client->request('GET', '/');
        self::assertSelectorTextSame(self::SIGNED_IN, 'Signed in as ' . $player->username);

        $player = $this->entityManager->find(UserEntity::class, $player->id);
        $player->status = $status;
        $this->entityManager->flush();
        $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists(self::SIGNED_IN);
    }

    public function testARoleChangeStillEndsTheSession(): void
    {
        $player = new UserEntity();
        $player->username = 'inactive-session-' . bin2hex(random_bytes(4));
        $player->setRoles(['ROLE_USER', 'ROLE_ADMIN']);
        $this->entityManager->persist($player);
        $this->entityManager->flush();
        $this->client->request('GET', '/login/test/' . $player->username);

        $player = $this->entityManager->find(UserEntity::class, $player->id);
        $player->setRoles(['ROLE_USER']);
        $this->entityManager->flush();
        $this->client->request('GET', '/');

        self::assertSelectorNotExists(self::SIGNED_IN);
    }
}
