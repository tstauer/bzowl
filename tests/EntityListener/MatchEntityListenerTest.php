<?php

declare(strict_types=1);

namespace App\Tests\EntityListener;

use App\Entity\MatchEntity;
use App\Entity\MatchParticipationEntity;
use App\Entity\MatchResultEntity;
use App\Entity\UserEntity;
use App\EntityListener\MatchEntityListener;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\UnitOfWork;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * "Last modified by" names the person who last changed a match after it was
 * entered. Entering a match is not a change (createdBy says who did it), and
 * neither is the rating replay that rewrites later matches' ratings.
 */
class MatchEntityListenerTest extends TestCase
{
    private const array RATINGS_ONLY = ['oldRating' => [1200, 1210], 'newRating' => [1225, 1236]];

    private Security&Stub $security;
    private EntityManagerInterface&Stub $em;
    private UnitOfWork&MockObject $uow;
    private MatchEntityListener $listener;

    /** @var array<int, array<string, array{mixed, mixed}>> changed fields per object id */
    private array $changeSets = [];

    protected function setUp(): void
    {
        $this->security = $this->createStub(Security::class);
        $this->em = $this->createStub(EntityManagerInterface::class);
        $this->uow = $this->createMock(UnitOfWork::class);

        $this->em->method('getUnitOfWork')->willReturn($this->uow);
        $this->em->method('getClassMetadata')->willReturn(new ClassMetadata(MatchEntity::class));
        // A changed row is a real edit (here: a corrected score) unless a test says otherwise.
        $this->uow->method('getEntityChangeSet')->willReturnCallback(
            fn(object $entity): array => $this->changeSets[spl_object_id($entity)] ?? ['score' => [3, 4]],
        );

        $this->listener = new MatchEntityListener($this->security);
    }

    public function testEditOfTheMatchStampsIt(): void
    {
        $user = new UserEntity();
        $match = new MatchEntity(new UserEntity());
        $this->security->method('getUser')->willReturn($user);

        $this->uow->expects($this->once())
            ->method('recomputeSingleEntityChangeSet')
            ->with($this->isInstanceOf(ClassMetadata::class), $match);

        $this->flush(updates: [$match]);

        $this->assertSame($user, $match->getLastModifiedBy());
        $this->assertNotNull($match->getLastModifiedAt());
    }

    public function testEnteringAMatchIsNotAModification(): void
    {
        // A new match arrives with its results and players in the same flush.
        $user = new UserEntity();
        $match = new MatchEntity($user);
        $participation = $this->participationOn($match);
        $this->security->method('getUser')->willReturn($user);

        $this->uow->expects($this->never())->method('recomputeSingleEntityChangeSet');

        $this->flush(inserts: [$match, $participation->matchResult, $participation]);

        $this->assertNull($match->getLastModifiedBy());
        $this->assertNull($match->getLastModifiedAt());
    }

    public function testWithoutUserContextNothingIsStamped(): void
    {
        // CLI fixtures and future API calls have no authenticated user.
        $this->security->method('getUser')->willReturn(null);
        $match = new MatchEntity(new UserEntity());

        $this->uow->expects($this->never())->method('recomputeSingleEntityChangeSet');

        $this->flush(updates: [$match]);

        $this->assertNull($match->getLastModifiedBy());
        $this->assertNull($match->getLastModifiedAt());
    }

    public function testScoreOnlyEditStampsParentMatch(): void
    {
        // A corrected score dirties only the MatchResultEntity, not the match itself.
        $user = new UserEntity();
        $match = new MatchEntity(new UserEntity());
        $result = $this->resultOn($match);
        $this->security->method('getUser')->willReturn($user);

        $this->uow->expects($this->once())
            ->method('recomputeSingleEntityChangeSet')
            ->with($this->isInstanceOf(ClassMetadata::class), $match);

        $this->flush(updates: [$result]);

        $this->assertSame($user, $match->getLastModifiedBy());
        $this->assertNotNull($match->getLastModifiedAt());
    }

    public function testRatingReplayDoesNotStampLaterMatches(): void
    {
        // An admin corrects an earlier match; the replay rewrites only the
        // ratings of this later match and its players. Nobody changed it.
        $match = new MatchEntity(new UserEntity());
        $participation = $this->participationOn($match);
        $this->changeSets[spl_object_id($participation->matchResult)] = self::RATINGS_ONLY;
        $this->changeSets[spl_object_id($participation)] = self::RATINGS_ONLY;
        $this->security->method('getUser')->willReturn(new UserEntity());

        $this->uow->expects($this->never())->method('recomputeSingleEntityChangeSet');

        $this->flush(updates: [$participation->matchResult, $participation]);

        $this->assertNull($match->getLastModifiedBy());
        $this->assertNull($match->getLastModifiedAt());
    }

    public function testScoreEditWithNewRatingsStampsTheMatch(): void
    {
        // The corrected match itself changes its score and, through it, its ratings.
        $user = new UserEntity();
        $match = new MatchEntity(new UserEntity());
        $result = $this->resultOn($match);
        $this->changeSets[spl_object_id($result)] = ['score' => [3, 4]] + self::RATINGS_ONLY;
        $this->security->method('getUser')->willReturn($user);

        $this->uow->expects($this->once())->method('recomputeSingleEntityChangeSet');

        $this->flush(updates: [$result]);

        $this->assertSame($user, $match->getLastModifiedBy());
    }

    public function testAddedTeamStampsParentMatch(): void
    {
        $user = new UserEntity();
        $match = new MatchEntity(new UserEntity());
        $this->security->method('getUser')->willReturn($user);

        $this->uow->expects($this->once())->method('recomputeSingleEntityChangeSet');

        $this->flush(inserts: [$this->resultOn($match)]);

        $this->assertSame($user, $match->getLastModifiedBy());
    }

    public function testAddedPlayerStampsParentMatch(): void
    {
        // Participant changes dirty a MatchParticipationEntity row, not the result.
        $user = new UserEntity();
        $participation = $this->participationOn($match = new MatchEntity(new UserEntity()));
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
        $participation = $this->participationOn($match = new MatchEntity(new UserEntity()));
        $this->security->method('getUser')->willReturn($user);

        $this->uow->expects($this->once())
            ->method('recomputeSingleEntityChangeSet')
            ->with($this->isInstanceOf(ClassMetadata::class), $match);

        $this->flush(deletions: [$participation]);

        $this->assertSame($user, $match->getLastModifiedBy());
    }

    public function testMatchBeingDeletedIsNotStamped(): void
    {
        $match = new MatchEntity(new UserEntity());
        $result = $this->resultOn($match);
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
        $match = new MatchEntity(new UserEntity());
        $result = $this->resultOn($match);
        $this->security->method('getUser')->willReturn($user);

        $this->uow->expects($this->once())
            ->method('recomputeSingleEntityChangeSet')
            ->with($this->isInstanceOf(ClassMetadata::class), $match);

        $this->flush(updates: [$match, $result]);

        $this->assertSame($user, $match->getLastModifiedBy());
    }

    private function resultOn(MatchEntity $match): MatchResultEntity
    {
        $result = new MatchResultEntity();
        $result->match = $match;

        return $result;
    }

    private function participationOn(MatchEntity $match): MatchParticipationEntity
    {
        $participation = new MatchParticipationEntity();
        $participation->matchResult = $this->resultOn($match);

        return $participation;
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
