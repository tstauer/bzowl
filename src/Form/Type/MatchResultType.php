<?php

declare(strict_types=1);

namespace App\Form\Type;

use App\Entity\MatchResultEntity;
use App\Entity\TeamEntity;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\Constraints\PositiveOrZero;

final class MatchResultType extends AbstractType
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => MatchResultEntity::class,
        ]);
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('team', EntityType::class, [
                'class' => TeamEntity::class,
                'choice_label' => 'name',
                'label' => 'Team',
                'constraints' => [new NotNull(message: 'Choose a team.')],
            ])
            // A team's match score cannot go below zero in BZFlag (individual
            // player scores can); `min` only guides the browser, the constraint
            // is the server-side rule.
            ->add('score', IntegerType::class, [
                'label' => 'Score',
                'attr' => ['min' => 0],
                'constraints' => [new PositiveOrZero()],
            ]);

        // PRE_SET_DATA, as these two follow the stored result: its color may be
        // another word, and its players may have left since.
        $builder->addEventListener(FormEvents::PRE_SET_DATA, static function (FormEvent $event): void {
            $result = $event->getData();
            $event->getForm()->add('teamColor', TeamColorType::class, [
                'label' => 'Team color',
                'required' => false,
                'stored_color' => $result instanceof MatchResultEntity ? $result->teamColor : null,
            ]);
            $event->getForm()->add('participants', PlayerAutocompleteType::class, [
                'label' => 'Players',
                'help' => 'match.help.participants',
                'by_reference' => false,
                'team' => $result instanceof MatchResultEntity ? $result->team : null,
                'stored' => $result instanceof MatchResultEntity ? $result->getParticipants() : [],
            ]);
        });
    }
}
