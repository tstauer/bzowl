<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\ServerApiTokenEntity;
use App\Entity\ServerEntity;
use App\Repository\ServerApiTokenRepository;
use App\Service\ServerApiTokenService;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * One token per game server. The website keeps only a hash of it, so a copy
 * of the database is not enough to send matches.
 */
final class ServerApiTokenServiceTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private ServerApiTokenService $service;
    private ServerApiTokenRepository $repository;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->entityManager->beginTransaction();
        $this->service = static::getContainer()->get(ServerApiTokenService::class);
        $this->repository = static::getContainer()->get(ServerApiTokenRepository::class);
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
    }

    public function testIssuedTokenIsLongAndRandom(): void
    {
        $first = $this->service->issue($this->persistServer());
        $second = $this->service->issue($this->persistServer());

        // 32 random bytes as hex: too long to guess, and plain ASCII for a config file.
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $first);
        self::assertNotSame($first, $second);
    }

    public function testReplacedTokenCarriesTheDateItWasIssued(): void
    {
        // The date answers "since when does this token work?" when an operator is locked out.
        $server = $this->persistServer();
        $this->service->issue($server);
        $stored = $this->repository->findOneBy(['server' => $server]);
        $stored->createdAt = new DateTimeImmutable('2026-01-01 00:00:00 UTC');
        $this->entityManager->flush();

        $this->service->issue($server);

        $this->entityManager->clear();
        $stored = $this->repository->findOneBy(['server' => $server->id]);
        self::assertGreaterThan(new DateTimeImmutable('2026-01-02 00:00:00 UTC'), $stored->createdAt);
    }

    public function testOnlyAHashOfTheTokenIsStored(): void
    {
        $server = $this->persistServer();

        $token = $this->service->issue($server);

        $stored = $this->repository->findOneBy(['server' => $server]);
        self::assertInstanceOf(ServerApiTokenEntity::class, $stored);
        self::assertNotSame($token, $stored->tokenHash);
        self::assertSame(hash('sha256', $token), $stored->tokenHash);
    }

    public function testTokenIdentifiesItsServer(): void
    {
        $server = $this->persistServer();
        $other = $this->persistServer();
        $token = $this->service->issue($server);
        $this->service->issue($other);

        self::assertSame($server, $this->service->findServer($token));
    }

    public function testUnknownTokenIdentifiesNoServer(): void
    {
        $this->service->issue($this->persistServer());

        self::assertNull($this->service->findServer(str_repeat('a', 64)));
        self::assertNull($this->service->findServer(''));
    }

    public function testIssuingAgainReplacesTheOldToken(): void
    {
        $server = $this->persistServer();
        $old = $this->service->issue($server);

        $new = $this->service->issue($server);

        self::assertNull($this->service->findServer($old));
        self::assertSame($server, $this->service->findServer($new));
        self::assertCount(1, $this->repository->findBy(['server' => $server]));
    }

    public function testRevokedTokenIdentifiesNoServer(): void
    {
        $server = $this->persistServer();
        $token = $this->service->issue($server);

        self::assertTrue($this->service->revoke($server));

        self::assertNull($this->service->findServer($token));
        self::assertFalse($this->service->hasToken($server));
    }

    public function testRevokingWithoutTokenChangesNothing(): void
    {
        self::assertFalse($this->service->revoke($this->persistServer()));
    }

    private function persistServer(): ServerEntity
    {
        $server = new ServerEntity();
        $server->name = 'token-test-' . bin2hex(random_bytes(6));
        $server->owner = 'token-test';
        $server->host = bin2hex(random_bytes(6)) . '.example.org';
        $this->entityManager->persist($server);
        $this->entityManager->flush();

        return $server;
    }
}
