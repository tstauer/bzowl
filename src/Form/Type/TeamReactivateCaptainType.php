<?php

declare(strict_types=1);

namespace App\Form\Type;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotNull;

/** The new captain of a team being reactivated (TeamController::reactivateTeam). */
final class TeamReactivateCaptainType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('captain', TeamlessPlayerAutocompleteType::class, [
            'label' => 'team.label.captain',
            'help' => $options['captain_hint'],
            'constraints' => [new NotNull(message: 'Choose a player without a team.')],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => null, 'captain_hint' => null]);
        $resolver->setAllowedTypes('captain_hint', ['null', 'string']);
    }
}
