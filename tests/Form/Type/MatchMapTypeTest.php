<?php

declare(strict_types=1);

namespace App\Tests\Form\Type;

use App\Form\Type\MatchMapType;
use App\Repository\MapAliasRepository;
use App\Repository\MatchRepository;
use App\Service\MapRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\ChoiceList\View\ChoiceView;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\Translation\IdentityTranslator;
use Symfony\Component\Validator\Validation;

/**
 * The map of a match: a list that fills itself from the maps of earlier
 * matches, and a text field for a map that was not played yet.
 */
final class MatchMapTypeTest extends TestCase
{
    /**
     * @param list<string> $played
     * @param list<string> $offered
     */
    #[DataProvider('offers')]
    public function testTheListOffersEachPlayedMapOnce(array $played, ?string $map, array $offered): void
    {
        $known = $this->field($map, $played)->createView()['known'];

        self::assertSame('match.label.not_known', $known->vars['placeholder']);
        self::assertSame(
            [...$offered, 'match.label.map_another'],
            array_values(array_map(static fn(ChoiceView $choice): string => (string) $choice->label, $known->vars['choices'])),
        );
        self::assertSame($map ?? '', $known->vars['value']);
    }

    /** @return iterable<string, array{list<string>, ?string, list<string>}> */
    public static function offers(): iterable
    {
        yield 'none yet' => [[], null, []];
        yield 'by the alphabet, whatever the case' => [['two castles', 'Pillbox', 'hix'], null, ['hix', 'Pillbox', 'two castles']];
        yield 'one entry for hix and HiX' => [['HiX', 'hix'], null, ['hix']];
        yield 'the spelling of the match itself' => [['HiX', 'hix'], 'HiX', ['HiX']];
        yield 'a map only this match has' => [['hix'], 'Pillbox', ['hix', 'Pillbox']];
        yield 'a name that counts as another map' => [['hix-2026', 'hix'], null, ['hix']];
        yield 'the other map without a match of its own' => [['hix-2026'], null, ['hix']];
        yield 'a match with a name that counts as another map' => [['hix-2026', 'hix'], 'hix-2026', ['hix']];
        yield 'a name of digits' => [['2026', 'hix'], '2026', ['2026', 'hix']];
    }

    /** @param array<string, string> $sent */
    #[DataProvider('answers')]
    public function testTheAnswer(array $sent, ?string $map): void
    {
        $field = $this->field('hix', ['hix', 'Pillbox']);
        $field->submit($sent);

        self::assertSame([], $this->errors($field));
        self::assertSame($map, $field->getData());
    }

    /** @return iterable<string, array{array<string, string>, ?string}> */
    public static function answers(): iterable
    {
        yield 'a known map' => [['known' => 'Pillbox', 'name' => ''], 'Pillbox'];
        yield 'not known' => [['known' => '', 'name' => ''], null];
        yield 'another map' => [['known' => '/', 'name' => 'Two Castles'], 'Two Castles'];
        yield 'another map, as the name of its file' => [['known' => '/', 'name' => ' maps/castles.bzw '], 'castles'];
        // The page hides the text field then, but the browser still sends it.
        yield 'a text left behind' => [['known' => 'Pillbox', 'name' => str_repeat('x', 101)], 'Pillbox'];
        yield 'a text left behind, not known' => [['known' => '', 'name' => 'Two Castles'], null];
        // The last match with that map was corrected while the form was open.
        yield 'a map no longer offered' => [['known' => 'Two Castles', 'name' => ''], 'Two Castles'];
        yield 'the longest name' => [['known' => '/', 'name' => str_repeat('ä', 100)], str_repeat('ä', 100)];
        yield 'too long only with its folder' => [['known' => '/', 'name' => str_repeat('x', 100) . '/hix'], 'hix'];
    }

    #[DataProvider('mistakes')]
    public function testAMistakeIsSaidAtTheNameAndTheFieldStaysOpen(string $name, string $message): void
    {
        $field = $this->field(null, ['hix']);
        $field->submit(['known' => '/', 'name' => $name]);

        self::assertSame(['name' => [$message]], $this->errors($field));
        self::assertSame('/', $field->createView()['known']->vars['value']);
    }

    /** @return iterable<string, array{string, string}> */
    public static function mistakes(): iterable
    {
        yield 'forgotten' => ['', 'Enter the name of the map, or choose “Not known”.'];
        yield 'nothing left of it' => [' .bzw', 'Enter the name of the map, or choose “Not known”.'];
        yield 'too long' => [str_repeat('ä', 112), 'A map name can have at most 100 characters (this one has 112).'];
    }

    public function testOnlyTheNameIsRequired(): void
    {
        $view = $this->field(null, [])->createView();

        self::assertSame([false, true], [$view['known']->vars['required'], $view['name']->vars['required']]);
    }

    /** @param list<string> $played */
    private function field(?string $map, array $played): FormInterface
    {
        $matches = $this->createStub(MatchRepository::class);
        $matches->method('findMaps')->willReturn($played);
        $aliases = $this->createStub(MapAliasRepository::class);
        $aliases->method('rules')->willReturn(MapRules::of(['hix-2026' => 'hix']));

        return Forms::createFormFactoryBuilder()
            ->addType(new MatchMapType($matches, $aliases, new IdentityTranslator()))
            ->addExtension(new ValidatorExtension(Validation::createValidator()))
            ->getFormFactory()
            ->create(MatchMapType::class, $map);
    }

    /** @return array<string, list<string>> field => messages */
    private function errors(FormInterface $form): array
    {
        $errors = [];
        foreach ($form->getErrors(true) as $error) {
            $errors[$error->getOrigin()?->getName() ?? ''][] = $error->getMessage();
        }

        return $errors;
    }
}
