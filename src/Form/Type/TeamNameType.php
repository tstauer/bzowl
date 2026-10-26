<?php

declare(strict_types=1);

namespace App\Form\Type;

use App\Entity\TeamEntity;
use Normalizer;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Regex;

/**
 * The team name field of the create and edit forms, with every rule for a
 * team name in one place:
 *
 * - Several spaces in a row count as one, so "Night  Shift" is "Night Shift".
 * - A name is required and has at most 50 characters (the database column).
 * - Letters, digits, spaces, punctuation, and symbols only: emoji
 *   and pictures differ from phone to phone, are read out as words, and do
 *   not show in the game; invisible characters make two names look the same.
 * - The player list shows "no team" for players without a team, so the names
 *   in team.reserved_names are refused, whatever their case, spaces, or
 *   punctuation: only letters and digits count ("(No-Team)" is "noteam").
 *
 * Whether another team has the name already is checked by the forms
 * (takenName()), because that needs the team itself.
 */
final class TeamNameType extends AbstractType
{
    /**
     * Letters of any language (with the vowel signs and accents some scripts
     * write after a letter), digits, the space, punctuation, and maths and
     * currency symbols such as + < = > | ~ $ €, plus ^ and `. Refused: emoji
     * and pictures (★), control characters, and anything Unicode marks as
     * invisible (\p{DI}), such as zero-width spaces and fillers that count as
     * letters but show nothing. Also refused: characters above U+FFFF, such as
     * bold maths letters ("𝐍"), because the name column stores at most three
     * bytes per character.
     */
    private const string ALLOWED_CHARACTERS = '/^(?!.*[\p{DI}\x{10000}-\x{10FFFF}])(?:\p{L}\p{M}*|[\p{N}\p{P}\p{Sm}\p{Sc}^` ])+$/u';

    /** @var list<string> the configured names that still have letters or digits */
    private readonly array $reservedNames;

    /**
     * @param array<string> $reservedNames a list, though a map from a YAML slip works too
     */
    public function __construct(array $reservedNames)
    {
        // A name like "---" would become empty and refuse every name without letters.
        $this->reservedNames = array_values(array_filter(
            $reservedNames,
            static fn (string $name): bool => self::lettersAndDigits($name) !== '',
        ));
    }

    public function getParent(): string
    {
        return TextType::class;
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        // Before the checks run, so they see the name as it will be stored and shown.
        $builder->addEventListener(FormEvents::PRE_SUBMIT, static function (FormEvent $event): void {
            $name = $event->getData();
            if (is_string($name)) {
                $event->setData(self::tidy($name));
            }
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'attr' => ['maxlength' => TeamEntity::NAME_MAX_LENGTH],
            // An empty name reaches the checks as '' instead of null, which the team cannot hold.
            'empty_data' => '',
        ]);

        // Added to whatever constraints a form passes, so its own checks cannot drop these.
        $rules = $this->rules();
        $resolver->setNormalizer(
            'constraints',
            static fn (Options $options, mixed $constraints): array => [...(array) $constraints, ...$rules],
        );
    }

    /**
     * Refuses a name another team has. MySQL compares names without case or
     * accents, so there "night shift" is taken by "Night Shift" too.
     */
    public static function takenName(): UniqueEntity
    {
        return new UniqueEntity(fields: ['name'], message: 'Another team already has this name.', errorPath: 'name');
    }

    /**
     * Any run of spaces, tabs, or line breaks becomes one space, and an accent
     * typed as a separate mark joins its letter ("e" + "´" is "é").
     */
    private static function tidy(string $name): string
    {
        $name = Normalizer::normalize($name) ?: $name;

        return (string) preg_replace('/\s+/u', ' ', $name);
    }

    /** @return list<Constraint> */
    private function rules(): array
    {
        $rules = [
            new NotBlank(message: 'A team needs a name.'),
            new Length(
                max: TeamEntity::NAME_MAX_LENGTH,
                maxMessage: 'A team name can have at most {{ limit }} characters (this one has {{ value_length }}).',
            ),
            new Regex(
                pattern: self::ALLOWED_CHARACTERS,
                message: 'A team name can use letters, digits, spaces, punctuation, and keyboard symbols, but no emoji.',
            ),
        ];

        if ($this->reservedNames !== []) {
            $rules[] = new Regex(
                pattern: $this->pattern(),
                message: $this->message(),
                match: false,
                normalizer: self::lettersAndDigits(...),
            );
        }

        return $rules;
    }

    /** Full-width or decomposed letters ("ｎｏｎｅ") count as the ordinary ones. */
    private static function lettersAndDigits(string $name): string
    {
        $name = Normalizer::normalize($name, Normalizer::FORM_KC) ?: $name;

        return mb_strtolower((string) preg_replace('/[^\p{L}\p{N}]+/u', '', $name));
    }

    private function pattern(): string
    {
        $names = array_map(
            static fn (string $name): string => preg_quote(self::lettersAndDigits($name), '/'),
            $this->reservedNames,
        );

        return '/^(?:' . implode('|', $names) . ')$/u';
    }

    /** 'This name is not allowed: "no team", "none", and "teamless" stand for players without a team.' */
    private function message(): string
    {
        $quoted = array_map(static fn (string $name): string => '"' . $name . '"', $this->reservedNames);
        $last = array_pop($quoted);
        $list = match (count($quoted)) {
            0 => $last,
            1 => $quoted[0] . ' and ' . $last,
            default => implode(', ', $quoted) . ', and ' . $last,
        };

        return sprintf(
            'This name is not allowed: %s %s for players without a team.',
            $list,
            $quoted === [] ? 'stands' : 'stand',
        );
    }
}
