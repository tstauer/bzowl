<?php

declare(strict_types=1);

namespace App\Tests\EntityListener;

use App\Entity\MatchEntity;
use App\Entity\MatchParticipationEntity;
use App\Entity\MatchResultEntity;
use App\Entity\UserEntity;
use App\EntityListener\MatchEntityListener;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\UnitOfWork;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;

class MatchEntityListenerTest extends TestCase
{
    private Security&Stub $security;
    private EntityManagerInterface&Stub $em;
    private UnitOfWork&MockObject $uow;
    private MatchEntityListener $listener;

    protected function setUp(): void
    {
        $this->security = $this->createStub(Security::class);
        $this->em = $this->createStub(EntityManagerInterface::class);
        $this->uow = $this->createMock(UnitOfWork::class);

        $this->em->method('getUnitOfWork')->willReturn($this->uow);
        $this->em->method('getClassMetadata')->willReturn(new ClassMetadata(MatchEntity::class));

        $this->listener = new MatchEntityListener($this->security);
    }

    public function testManualUpdateStampsMatch(): void
    {
        // Updates always come from a manual GUI edit by an authenticated user.
        $user = new UserEntity();
        $match = new MatchEntity();
        $this->security->method('getUser')->willReturn($user);

        $this->uow->expects($this->once())
            ->method('recomputeSingleEntityChangeSet')
            ->with($this->isInstanceOf(ClassMetadata::class), $match);

        $this->flush(updates: [$match]);

        $this->assertSame($user, $match->getLastModifiedBy());
        $this->assertNotNull($match->getLastModifiedAt());
    }

    public function testGuiCreateStampsNewMatch(): void
    {
        $user = new UserEntity();
        $match = new MatchEntity();
        $this->security->method('getUser')->willReturn($user);

        $this->uow->expects($this->once())->method('recomputeSingleEntityChangeSet');

        $this->flush(inserts: [$match]);

        $this->assertSame($user, $match->getLastModifiedBy());
        $this->assertNotNull($match->getLastModifiedAt());
    }

    public function testInsertWithoutUserContextLeavesFieldsUntouched(): void
    {
        // CLI fixtures and future API calls have no authenticated user.
        $this->security->method('getUser')->willReturn(null);
        $match = new MatchEntity();

        $this->uow->expects($this->never())->method('recomputeSingleEntityChangeSet');

        $this->flush(inserts: [$match]);

        $this->assertNull($match->getLastModifiedBy());
        $this->assertNull($match->getLastModifiedAt());
    }

    public function testExplicitlySeededInsertIsNotOverwritten(): void
    {
        // Fixtures seed a historical editor; explicit values must survive the flush.
        $fixtureUser = new UserEntity();
        $fixtureDate = new DateTimeImmutable('2020-01-01 12:00:00');
        $match = (new MatchEntity())
            ->setLastModifiedBy($fixtureUser)
            ->setLastModifiedAt($fixtureDate);
        $this->security->method('getUser')->willReturn(new UserEntity());

        $this->uow->expects($this->never())->method('recomputeSingleEntityChangeSet');

        $this->flush(inserts: [$match]);

        $this->assertSame($fixtureUser, $match->getLastModifiedBy());
        $this->assertSame($fixtureDate, $match->getLastModifiedAt());
    }

    public function testScoreOnlyEditStampsParentMatch(): void
    {
        // A corrected score dirties only the MatchResultEntity, not the match itself.
        $user = new UserEntity();
        $match = new MatchEntity();
        $result = new MatchResultEntity();
        $result->match = $match;
        $this->security->method('getUser')->willReturn($user);

        $this->uow->expects($this->once())
            ->method('recomputeSingleEntityChangeSet')
            ->with($this->isInstanceOf(ClassMetadata::class), $match);

        $this->flush(updates: [$result]);

        $this->assertSame($user, $match->getLastModifiedBy());
        $this->assertNotNull($match->getLastModifiedAt());
    }

    public function testAddedPlayerStampsParentMatch(): void
    {
        // Participant changes dirty a MatchParticipationEntity row, not the result.
        $user = new UserEntity();
        $participation = $this->participationOn($match = new MatchEntity());
        $this->security->method('getUser')->willReturn($user);

        $this->uow->expects($this->once())
            ->method('recomputeSingleEntityChangeSet')
            ->with($this->isInstanceOf(ClassMetadata::class), $match);

        $this->flush(inserts: [$participation]);

        $this->assertSame($user, $match->getLastModifiedBy());
    }

    public function testRemovedPlayerStampsParentMatch(): void
    {
        // Orphaned participation rows keep their matchResult back-reference
        // (see MatchResultEntity::removeParticipation), so deletions stamp too.
        $user = new UserEntity();
        $participation = $this->participationOn($match = new MatchEntity());
        $this->security->method('getUser')->willReturn($user);

        $this->uow->expects($this->once())
            ->method('recomputeSingleEntityChangeSet')
            ->with($this->isInstanceOf(ClassMetadata::class), $match);

        $this->flush(deletions: [$participation]);

        $this->assertSame($user, $match->getLastModifiedBy());
    }

    public function testRatingReplayUpdateStampsParentMatch(): void
    {
        // The rating replay only dirties oldRating/newRating on the rows.
        $user = new UserEntity();
        $participation = $this->participationOn($match = new MatchEntity());
        $this->security->method('getUser')->willReturn($user);

        $this->uow->expects($this->once())
            ->method('recomputeSingleEntityChangeSet')
            ->with($this->isInstanceOf(ClassMetadata::class), $match);

        $this->flush(updates: [$participation]);

        $this->assertSame($user, $match->getLastModifiedBy());
    }

    private function participationOn(MatchEntity $match): MatchParticipationEntity
    {
        $result = new MatchResultEntity();
        $result->match = $match;
        $participation = new MatchParticipationEntity();
        $participation->matchResult = $result;

        return $participation;
    }

    public function testMatchBeingDeletedIsNotStamped(): void
    {
        $match = new MatchEntity();
        $result = new MatchResultEntity();
        $result->match = $match;
        $this->security->method('getUser')->willReturn(new UserEntity());

        $this->uow->expects($this->never())->method('recomputeSingleEntityChangeSet');

        $this->flush(deletions: [$match, $result]);

        $this->assertNull($match->getLastModifiedBy());
        $this->assertNull($match->getLastModifiedAt());
    }

    public function testMatchIsStampedOnlyOncePerFlush(): void
    {
        // Match edit plus its changed results arrive in the same flush.
        $user = new UserEntity();
        $match = new MatchEntity();
        $result = new MatchResultEntity();
        $result->match = $match;
        $this->security->method('getUser')->willReturn($user);

        $this->uow->expects($this->once())
            ->method('recomputeSingleEntityChangeSet')
            ->with($this->isInstanceOf(ClassMetadata::class), $match);

        $this->flush(updates: [$match, $result]);

        $this->assertSame($user, $match->getLastModifiedBy());
    }

    /**
     * @param object[] $inserts
     * @param object[] $updates
     * @param object[] $deletions
     */
    private function flush(array $inserts = [], array $updates = [], array $deletions = []): void
    {
        $this->uow->method('getScheduledEntityInsertions')->willReturn($inserts);
        $this->uow->method('getScheduledEntityUpdates')->willReturn($updates);
        $this->uow->method('getScheduledEntityDeletions')->willReturn($deletions);

        $this->listener->onFlush(new OnFlushEventArgs($this->em));
    }
}
