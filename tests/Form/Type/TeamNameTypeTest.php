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

    /**
     * "Night  Shift" would sit next to "Night Shift" in a list, look the same,
     * and sound the same to a screen reader, so it is stored as "Night Shift".
     *
     * @return iterable<string, array{string}>
     */
    public static function spacedNames(): iterable
    {
        yield 'two spaces' => ['Night  Shift'];
        yield 'tab' => ["Night\tShift"];
        yield 'newline' => ["Night\nShift"];
        yield 'no-break space' => ["Night\u{00A0}Shift"];
        yield 'ideographic space' => ["Night\u{3000}Shift"];
        yield 'spaces at the ends' => ['  Night   Shift  '];
        yield 'tab and no-break space at the ends' => ["\t\u{00A0}Night Shift\u{00A0}\n"];
    }

    #[DataProvider('spacedNames')]
    public function testSeveralSpacesInARowCountAsOne(string $name): void
    {
        $form = $this->containerFormFactory()->create(TeamNameType::class);
        $form->submit($name);

        self::assertTrue($form->isValid(), (string) $form->getErrors());
        self::assertSame('Night Shift', $form->getData());
        self::assertSame('Night Shift', $form->getViewData(), 'the form shows the name as it is stored');
    }

    /** Some keyboards send "é" as "e" plus an accent; stored, it is one letter either way. */
    public function testAccentsAreStoredAsOneLetter(): void
    {
        $form = $this->containerFormFactory()->create(TeamNameType::class);
        $form->submit("Cafe\u{0301}");

        self::assertTrue($form->isValid(), (string) $form->getErrors());
        self::assertSame("Caf\u{00E9}", $form->getData());
    }

    /** @return iterable<string, array{string}> */
    public static function emptyNames(): iterable
    {
        yield 'nothing' => [''];
        yield 'only spaces' => ['   '];
    }

    /** An empty name used to end on an error page. */
    #[DataProvider('emptyNames')]
    public function testAnEmptyNameIsRefused(string $name): void
    {
        $form = $this->containerFormFactory()->create(TeamNameType::class);
        $form->submit($name);

        self::assertFalse($form->isValid());
        self::assertSame('A team needs a name.', $form->getErrors()[0]->getMessage());
    }

    public function testNamesUpTo50CharactersAreAccepted(): void
    {
        $form = $this->containerFormFactory()->create(TeamNameType::class);
        $form->submit(str_repeat('x', 50));

        self::assertTrue($form->isValid(), (string) $form->getErrors());
        self::assertSame(50, $form->createView()->vars['attr']['maxlength'] ?? null);
    }

    /** The database column holds 50 characters; a longer name used to end on an error page. */
    public function testLongerNamesAreRefusedWithTheirLength(): void
    {
        $form = $this->containerFormFactory()->create(TeamNameType::class);
        $form->submit(str_repeat('x', 52));

        self::assertFalse($form->isValid());
        self::assertSame(
            'A team name can have at most 50 characters (this one has 52).',
            $form->getErrors()[0]->getMessage(),
        );
    }

    /**
     * Emoji and pictures differ from phone to phone, are read out as words
     * ("owl"), and cannot show in the game; invisible characters make two
     * names look the same. The database cannot store emoji either.
     *
     * @return iterable<string, array{string}>
     */
    public static function namesWithPicturesOrInvisibleCharacters(): iterable
    {
        yield 'emoji' => ['Night Shift 🦉'];
        yield 'keycap emoji' => ["1\u{FE0F}\u{20E3} Team"];
        yield 'picture symbol' => ['★ Stars'];
        yield 'zero-width space' => ["Night\u{200B}Shift"];
        yield 'zero-width joiner' => ["Night\u{200D}Shift"];
        yield 'control character' => ["Night\u{0007}Shift"];
        yield 'invisible filler that counts as a letter' => ["Night\u{3164}Shift"];
        yield 'only an invisible filler' => ["\u{3164}"];
        yield 'accent without a letter' => ["\u{0301}Night"];
        // The name column stores up to three bytes per character; these need four.
        yield 'bold maths letter' => ["\u{1D40D}ight Shift"];
        yield 'bold maths digit' => ["Team \u{1D7CE}"];
        yield 'rare Chinese character' => ["\u{20000} Team"];
    }

    #[DataProvider('namesWithPicturesOrInvisibleCharacters')]
    public function testEmojiPicturesAndInvisibleCharactersAreRefused(string $name): void
    {
        $form = $this->containerFormFactory()->create(TeamNameType::class);
        $form->submit($name);

        self::assertFalse($form->isValid());
        self::assertSame(
            'A team name can use letters, digits, spaces, punctuation, and keyboard symbols, but no emoji.',
            $form->getErrors()[0]->getMessage(),
        );
    }

    /** @return iterable<string, array{string}> */
    public static function namesWithEverydayCharacters(): iterable
    {
        yield 'clan tag and accent' => ['|OG| Café'];
        yield 'hyphen and apostrophe' => ["Kuphal-D'Amore"];
        yield 'umlaut and ampersand' => ['Müller & Co.'];
        yield 'every keyboard symbol' => ['!"#$%&\'()*+,-./:;<=>?@[\]^_`{|}~'];
        yield 'Greek letters' => ['Ελληνική ομάδα'];
        yield 'Hindi, with vowel signs' => ['हिन्दी टीम'];
        yield 'Thai, with vowel signs' => ['ทีมไทย'];
        yield 'Hebrew, with vowel points' => ['שָׁלוֹם'];
        yield 'maths and currency symbols' => ['∞ € ←'];
    }

    #[DataProvider('namesWithEverydayCharacters')]
    public function testLettersDigitsPunctuationAndKeyboardSymbolsAreAllowed(string $name): void
    {
        $form = $this->containerFormFactory()->create(TeamNameType::class);
        $form->submit($name);

        self::assertTrue($form->isValid(), (string) $form->getErrors());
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
