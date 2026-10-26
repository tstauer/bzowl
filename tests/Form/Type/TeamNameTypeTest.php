<?php

declare(strict_types=1);

namespace App\Tests\Form\Type;

use App\Form\Type\TeamNameType;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Validation;

/**
 * The player list shows "no team" for players without a team. A team with
 * such a name would look the same, even more so in greyscale or read out by
 * a screen reader, so the reserved names (team.reserved_names) are refused
 * however they are written.
 */
final class TeamNameTypeTest extends KernelTestCase
{
    private const string MESSAGE = 'This name is not allowed: "no team", "none", and "teamless" stand for players without a team.';

    /** @return iterable<string, array{string}> */
    public static function reservedSpellings(): iterable
    {
        foreach (['no team', 'No Team', 'noteam', 'no-team', '(no team)', 'None', '(none)', 'TEAMLESS', 'team-less'] as $name) {
            yield $name => [$name];
        }
    }

    /** @return iterable<string, array{string}> */
    public static function ordinaryNames(): iterable
    {
        foreach (['Night Shift', 'Team No', 'None Shall Pass', 'Teamless Wonders', 'no team 2'] as $name) {
            yield $name => [$name];
        }
    }

    #[DataProvider('reservedSpellings')]
    public function testReservedNamesAreRefusedInAnySpelling(string $name): void
    {
        $form = $this->containerFormFactory()->create(TeamNameType::class);
        $form->submit($name);

        self::assertFalse($form->isValid());
        self::assertSame(self::MESSAGE, $form->getErrors()[0]->getMessage());
    }

    #[DataProvider('ordinaryNames')]
    public function testOrdinaryNamesAreAccepted(string $name): void
    {
        $form = $this->containerFormFactory()->create(TeamNameType::class);
        $form->submit($name);

        self::assertTrue($form->isValid(), (string) $form->getErrors());
    }

    public function testALeagueCanChooseItsOwnList(): void
    {
        $formFactory = $this->formFactoryWithReservedNames(['solo']);

        $solo = $formFactory->create(TeamNameType::class);
        $solo->submit('Solo');
        self::assertFalse($solo->isValid());
        self::assertSame(
            'This name is not allowed: "solo" stands for players without a team.',
            $solo->getErrors()[0]->getMessage(),
        );

        $none = $formFactory->create(TeamNameType::class);
        $none->submit('none');
        self::assertTrue($none->isValid());
    }

    public function testAnEmptyListAllowsEveryName(): void
    {
        $form = $this->formFactoryWithReservedNames([])->create(TeamNameType::class);
        $form->submit('no team');

        self::assertTrue($form->isValid());
    }

    /** A form that adds its own checks to the field must not lose this one. */
    public function testOwnConstraintsKeepTheCheck(): void
    {
        $form = $this->containerFormFactory()->create(TeamNameType::class, null, [
            'constraints' => [new Length(max: 100)],
        ]);
        $form->submit('none');

        self::assertFalse($form->isValid());
    }

    /** YAML turns a list into a map with one wrong indentation. */
    public function testAListWrittenAsAMapStillWorks(): void
    {
        $form = $this->formFactoryWithReservedNames(['a' => 'none', 'b' => 'teamless'])->create(TeamNameType::class);
        $form->submit('Teamless');

        self::assertSame(
            'This name is not allowed: "none" and "teamless" stand for players without a team.',
            $form->getErrors()[0]->getMessage(),
        );
    }

    /** A configured name without letters or digits would refuse every such name. */
    public function testANameWithoutLettersIsIgnored(): void
    {
        $form = $this->formFactoryWithReservedNames(['---', 'none'])->create(TeamNameType::class);
        $form->submit('!!!');

        self::assertTrue($form->isValid(), (string) $form->getErrors());
    }

    /** Full-width letters ("ｎｏｎｅ") read the same as ordinary ones. */
    public function testFullWidthLettersCountAsOrdinaryLetters(): void
    {
        $form = $this->containerFormFactory()->create(TeamNameType::class);
        $form->submit('ｎｏｎｅ');

        self::assertFalse($form->isValid());
    }

    private function containerFormFactory(): FormFactoryInterface
    {
        self::bootKernel();

        return self::getContainer()->get('form.factory');
    }

    /** @param array<string> $reservedNames */
    private function formFactoryWithReservedNames(array $reservedNames): FormFactoryInterface
    {
        return Forms::createFormFactoryBuilder()
            ->addExtension(new ValidatorExtension(Validation::createValidator()))
            ->addType(new TeamNameType($reservedNames))
            ->getFormFactory();
    }
}
