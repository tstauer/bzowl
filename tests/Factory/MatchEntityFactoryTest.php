<?php

declare(strict_types=1);

namespace App\Tests\Factory;

use App\Entity\UserEntity;
use App\Factory\MatchEntityFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

/**
 * A fixture match that does not name who entered it borrows an existing user,
 * so creating many matches does not quietly fill the player list. Each test
 * runs in a transaction that is rolled back on teardown.
 */
final class MatchEntityFactoryTest extends KernelTestCase
{
    use Factories;

    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->entityManager->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
    }

    public function testMatchWithoutEntererReusesAnExistingUser(): void
    {
        $usersBefore = $this->countUsers();

        $match = MatchEntityFactory::createOne();

        $this->assertSame($usersBefore, $this->countUsers());
        $this->assertNotNull($match->createdBy->id);
    }

    public function testEntryTimeFollowsTheEndOfTheMatch(): void
    {
        $match = MatchEntityFactory::createOne();

        $this->assertEquals(
            $match->timestamp->add($match->duration)->modify('+10 minutes'),
            $match->createdAt,
        );
    }

    private function countUsers(): int
    {
        return $this->entityManager->getRepository(UserEntity::class)->count([]);
    }
}
