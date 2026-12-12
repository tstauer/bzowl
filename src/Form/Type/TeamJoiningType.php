<?php

declare(strict_types=1);

namespace App\Form\Type;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Who may join a team, as two choice cards (the form theme's choice_cards
 * block); the section's legend "Joining" names them.
 */
final class TeamJoiningType extends AbstractType
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'label' => false,
            'expanded' => true,
            'block_prefix' => 'choice_cards',
            'choices' => ['team.joining.public' => true, 'team.joining.invite' => false],
            'choice_value' => static fn(?bool $public): ?string => $public === null ? null : ($public ? 'public' : 'invite'),
        ]);
    }

    public function getParent(): string
    {
        return ChoiceType::class;
    }
}
