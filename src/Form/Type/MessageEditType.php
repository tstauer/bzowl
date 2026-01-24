<?php

namespace App\Form\Type;

use App\Entity\MessageEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Enum\UserStatusEnum;
use App\Repository\TeamRepository;
use App\Repository\UserRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class MessageEditType extends AbstractType
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => MessageEntity::class,
        ]);
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('subject', TextType::class, ['attr' => ['maxlength' => 255]])
            ->add('content', TextareaType::class, ['attr' => ['maxlength' => 65535]])
            ->add('addressedTeams', EntityType::class, [
                'class' => TeamEntity::class,
                'choice_label' => 'name',
                'multiple' => true,
                'required' => false,
                'label' => 'Recipients (Teams)',
                'query_builder' => function (TeamRepository $er) {
                    return $er->createQueryBuilder('t')
                        ->where('t.isDeactivated = :isDeactivated')
                        ->setParameter('isDeactivated', false)
                        ->orderBy('t.name', 'ASC');
                },
            ])
            ->add('addressedUsers', EntityType::class, [
                'class' => UserEntity::class,
                'choice_label' => 'username',
                'multiple' => true,
                'required' => false,
                'label' => 'Recipients (Users)',
                'query_builder' => function (UserRepository $er) {
                    return $er->createQueryBuilder('u')
                        ->where('u.status = :status')
                        ->setParameter('status', UserStatusEnum::ACTIVE)
                        ->orderBy('u.username', 'ASC');
                },
            ])
            ->add('save', SubmitType::class);
    }
}
