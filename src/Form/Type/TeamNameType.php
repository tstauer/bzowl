<?php

declare(strict_types=1);

namespace App\Form\Type;

use Normalizer;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Regex;

/**
 * The team name field of the create and edit forms. The player list shows
 * "no team" for players without a team; a team with that name would look
 * the same, even in greyscale or read out by a screen reader. So the names
 * in team.reserved_names are refused, whatever their case, spaces, or
 * punctuation: only letters and digits count ("(No-Team)" is "noteam").
 */
final class TeamNameType extends AbstractType
{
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

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['attr' => ['maxlength' => 100]]);

        if ($this->reservedNames === []) {
            return;
        }

        // Added to whatever constraints a form passes, so its own checks cannot drop this one.
        $reserved = new Regex(
            pattern: $this->pattern(),
            message: $this->message(),
            match: false,
            normalizer: self::lettersAndDigits(...),
        );
        $resolver->setNormalizer(
            'constraints',
            static fn (Options $options, mixed $constraints): array => [...(array) $constraints, $reserved],
        );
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
