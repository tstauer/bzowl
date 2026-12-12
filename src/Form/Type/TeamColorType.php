<?php

declare(strict_types=1);

namespace App\Form\Type;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The color a team played in, one of the game's, each with its dot (the form
 * theme's color_choices block; the dots' colors are in pages/match.scss).
 */
final class TeamColorType extends AbstractType
{
    private const array COLORS = ['red', 'green', 'blue', 'purple', 'rogue'];

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'expanded' => true,
            'placeholder' => false,
            'block_prefix' => 'color_choices',
            // Colors were typed by hand before: another word stays a choice, so saving keeps it.
            'stored_color' => null,
            'choices' => static function (Options $options): array {
                $stored = $options['stored_color'];
                $known = $stored === null || $stored === '' || in_array(strtolower($stored), self::COLORS, true);

                return [...self::COLORS, ...($known ? [] : [$stored])];
            },
            'choice_value' => static fn(?string $color): ?string => $color === null ? null : strtolower($color),
            'choice_label' => static fn(string $color): string => ucfirst($color),
        ]);
        $resolver->setAllowedTypes('stored_color', ['null', 'string']);
    }

    public function getParent(): string
    {
        return ChoiceType::class;
    }
}
