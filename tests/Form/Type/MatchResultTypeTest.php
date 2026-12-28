<?php

declare(strict_types=1);

namespace App\Tests\Form\Type;

use App\Entity\MatchParticipationEntity;
use App\Entity\MatchResultEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Form\Type\MatchResultType;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\FormFactoryInterface;

/**
 * The participants multi-select no longer maps to a plain user collection:
 * PropertyAccessor must round-trip through getParticipants() +
 * addParticipant()/removeParticipant() and leave a participation row per
 * selected user (the rows that carry the player ratings). Each test runs in
 * a transaction that is rolled back on teardown.
 */
final class MatchResultTypeTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private FormFactoryInterface $formFactory;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->formFactory = self::getContainer()->get('form.factory');
        $this->entityManager->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
    }

    public function testSubmitMapsSelectedUsersToParticipationRows(): void
    {
        $team = $this->persistTeam();
        $playerA = $this->persistUser();
        $playerB = $this->persistUser();

        $result = new MatchResultEntity();
        $form = $this->formFactory->create(MatchResultType::class, $result, ['csrf_protection' => false]);
        $form->submit([
            'team' => (string) $team->id,
            'score' => '3',
            'teamColor' => 'red',
            'participants' => [(string) $playerA->id, (string) $playerB->id],
        ]);

        self::assertTrue($form->isSynchronized());
        self::assertTrue($form->isValid());
        self::assertSame(
            [$playerA->id, $playerB->id],
            array_map(static fn(UserEntity $u): ?int => $u->id, $result->getParticipants()),
        );
        self::assertCount(2, $result->participations);
        foreach ($result->participations as $participation) {
            self::assertSame($result, $participation->matchResult);
        }
    }

    public function testSubmitRemovesDeselectedParticipants(): void
    {
        $team = $this->persistTeam();
        $playerA = $this->persistUser();
        $playerB = $this->persistUser();

        $result = new MatchResultEntity();
        $result->addParticipant($playerA);
        $result->addParticipant($playerB);

        $form = $this->formFactory->create(MatchResultType::class, $result, ['csrf_protection' => false]);
        $form->submit([
            'team' => (string) $team->id,
            'score' => '1',
            'teamColor' => 'blue',
            'participants' => [(string) $playerB->id],
        ]);

        self::assertTrue($form->isSynchronized());
        self::assertTrue($form->isValid());
        self::assertSame([$playerB->id], array_map(static fn(UserEntity $u): ?int => $u->id, $result->getParticipants()));
    }

    public function testSubmitWithoutPlayersLeavesParticipationsEmpty(): void
    {
        // Participants stay optional (best effort): the form must accept a
        // result without any selection.
        $team = $this->persistTeam();

        $result = new MatchResultEntity();
        $form = $this->formFactory->create(MatchResultType::class, $result, ['csrf_protection' => false]);
        $form->submit([
            'team' => (string) $team->id,
            'score' => '0',
            'teamColor' => '',
            'participants' => [],
        ]);

        self::assertTrue($form->isSynchronized());
        self::assertTrue($form->isValid());
        self::assertSame([], $result->getParticipants());
    }

    public function testNoLeagueTeamStoresNoTeam(): void
    {
        $result = new MatchResultEntity();
        $result->team = $this->persistTeam();
        $form = $this->formFactory->create(MatchResultType::class, $result, ['csrf_protection' => false]);
        $form->submit(['team' => 'none', 'score' => '3', 'teamColor' => 'red', 'participants' => []]);

        self::assertTrue($form->isValid(), (string) $form->getErrors(true));
        self::assertNull($result->team);
        self::assertSame('red', $result->teamColor);
    }

    /** A forgotten field is no answer, so a new side starts on neither. */
    public function testANewSideHasNoTeamYetAndAStoredOneSaysNoLeagueTeam(): void
    {
        $team = $this->persistTeam();
        $value = fn (MatchResultEntity $result): string => $this->formFactory->create(MatchResultType::class, $result)->createView()['team']->vars['value'];

        $new = new MatchResultEntity();
        $stored = new MatchResultEntity();
        $stored->id = 7;
        $withTeam = new MatchResultEntity();
        $withTeam->team = $team;

        self::assertSame(['', 'none', (string) $team->id], [$value($new), $value($stored), $value($withTeam)]);
    }

    public function testNoLeagueTeamComesFirstThenEveryTeam(): void
    {
        $team = $this->persistTeam();
        $team->isDeactivated = true;
        $this->entityManager->flush();

        $field = $this->formFactory->create(MatchResultType::class, new MatchResultEntity())->createView()['team'];
        $choices = array_values(array_map(static fn ($choice): array => [$choice->value, $choice->label], $field->vars['choices']));

        self::assertSame('Choose a team', self::getContainer()->get('translator')->trans($field->vars['placeholder']));
        self::assertSame(['none', 'No league team'], $choices[0]);
        self::assertContains([(string) $team->id, $team->name], $choices, 'an old match may name a deactivated team');
    }

    /** The database takes a side without a team now, so the form has to ask for one. */
    public function testAnEmptyTeamIsRefused(): void
    {
        $result = new MatchResultEntity();
        $form = $this->formFactory->create(MatchResultType::class, $result, ['csrf_protection' => false]);
        $form->submit(['team' => '', 'score' => '3', 'teamColor' => 'red', 'participants' => []]);

        self::assertTrue($form->isSynchronized());
        self::assertFalse($form->isValid());
        self::assertSame('Choose a team.', $form->get('team')->getErrors()[0]->getMessage());
    }

    /** A 0 nobody typed would store a forgotten score as a draw. */
    public function testANewSideHasNoScoreYetAndAStoredOneShowsIts(): void
    {
        $value = fn (MatchResultEntity $result): string => $this->formFactory->create(MatchResultType::class, $result)->createView()['score']->vars['value'];

        $stored = new MatchResultEntity();
        $stored->id = 7;

        self::assertSame(['', '0'], [$value(new MatchResultEntity()), $value($stored)]);
    }

    #[TestWith([null], 'new')]
    #[TestWith([7], 'stored')]
    public function testAnEmptyScoreIsRefused(?int $id): void
    {
        $result = new MatchResultEntity();
        $result->id = $id;
        $form = $this->formFactory->create(MatchResultType::class, $result, ['csrf_protection' => false]);
        $form->submit(['team' => (string) $this->persistTeam()->id, 'score' => '', 'teamColor' => 'red', 'participants' => []]);

        self::assertFalse($form->isValid());
        self::assertSame(['Enter the score.'], array_map(static fn ($error): string => $error->getMessage(), [...$form->get('score')->getErrors()]));
        self::assertSame('', $form->createView()['score']->vars['value']);
    }

    public function testSubmitRejectsNegativeScore(): void
    {
        // Team match scores cannot be negative in BZFlag; the browser `min`
        // attribute alone would let a crafted request through.
        $team = $this->persistTeam();

        $result = new MatchResultEntity();
        $form = $this->formFactory->create(MatchResultType::class, $result, ['csrf_protection' => false]);
        $form->submit([
            'team' => (string) $team->id,
            'score' => '-7',
            'teamColor' => 'red',
            'participants' => [],
        ]);

        self::assertTrue($form->isSynchronized());
        self::assertFalse($form->isValid());
        self::assertCount(1, $form->get('score')->getErrors());
    }

    private function persistTeam(): TeamEntity
    {
        $team = new TeamEntity(null);
        $team->name = 'form-test-' . bin2hex(random_bytes(6));
        $this->entityManager->persist($team);
        $this->entityManager->flush();

        return $team;
    }

    private function persistUser(): UserEntity
    {
        $user = new UserEntity();
        $user->username = 'form-test-' . bin2hex(random_bytes(6));
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }
}
