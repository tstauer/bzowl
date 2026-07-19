<?php

declare(strict_types=1);

namespace App\Form\Type;

use App\Entity\MatchResultEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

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
            ])
            ->add('score', IntegerType::class, [
                'label' => 'Score',
                'attr' => ['min' => 0],
            ])
            ->add('teamColor', TextType::class, [
                'label' => 'Team Color',
                'required' => false,
                'attr' => ['maxlength' => 20],
            ])
            ->add('participants', EntityType::class, [
                'class' => UserEntity::class,
                'choice_label' => 'username',
                'label' => 'Players',
                'multiple' => true,
                'required' => false,
                'by_reference' => false,
            ]);
    }
}
