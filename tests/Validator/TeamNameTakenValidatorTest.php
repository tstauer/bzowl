<?php

declare(strict_types=1);

namespace App\Tests\Validator;

use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Validator\TeamNameTaken;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\ConstraintViolationListInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * A name another team has is refused at the name field, quoted as the
 * reference does; a team keeps its own name when it is saved unchanged.
 */
final class TeamNameTakenValidatorTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->entityManager->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
    }

    public function testAnotherTeamsNameIsRefusedAtTheNameField(): void
    {
        $taken = $this->persistTeam('Night Shift ' . bin2hex(random_bytes(3)));
        $team = new TeamEntity(new UserEntity());
        $team->name = $taken->name;

        $violations = $this->validate($team);

        self::assertCount(1, $violations);
        self::assertSame('name', $violations[0]->getPropertyPath());
        self::assertSame(sprintf('“%s” is already a team. Choose another name.', $taken->name), $violations[0]->getMessage());
    }

    public function testATeamSavedWithItsOwnNameIsNotRefused(): void
    {
        $team = $this->persistTeam('Night Shift ' . bin2hex(random_bytes(3)));

        self::assertCount(0, $this->validate($team));
    }

    public function testAFreeNameIsNotRefused(): void
    {
        $team = new TeamEntity(new UserEntity());
        $team->name = 'Free name ' . bin2hex(random_bytes(3));

        self::assertCount(0, $this->validate($team));
    }

    private function validate(TeamEntity $team): ConstraintViolationListInterface
    {
        return static::getContainer()->get(ValidatorInterface::class)->validate($team, new TeamNameTaken());
    }

    private function persistTeam(string $name): TeamEntity
    {
        $captain = new UserEntity();
        $captain->username = 'name-taken-' . bin2hex(random_bytes(4));
        $this->entityManager->persist($captain);
        $team = new TeamEntity($captain);
        $team->name = $name;
        $this->entityManager->persist($team);
        $this->entityManager->flush();

        return $team;
    }
}
