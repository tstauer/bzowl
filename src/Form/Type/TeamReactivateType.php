<?php

declare(strict_types=1);

namespace App\Form\Type;

use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Enum\UserStatusEnum;
use App\Repository\TeamRepository;
use App\Repository\UserRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class TeamReactivateType extends AbstractType
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => null,
        ]);
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('team', EntityType::class, [
                'class' => TeamEntity::class,
                'choice_label' => 'name',
                'label' => 'Deactivated team',
                'query_builder' => function (TeamRepository $repository) {
                    return $repository->createQueryBuilder('t')
                        ->where('t.isDeactivated = :isDeactivated')
                        ->setParameter('isDeactivated', true)
                        ->orderBy('t.name', 'ASC');
                },
            ])
            ->add('owner', EntityType::class, [
                'class' => UserEntity::class,
                'choice_label' => 'username',
                'label' => 'New team owner',
                'query_builder' => function (UserRepository $repository) {
                    return $repository->createQueryBuilder('u')
                        ->where('u.team IS NULL')
                        ->andWhere('u.status = :status')
                        ->setParameter('status', UserStatusEnum::ACTIVE)
                        ->orderBy('u.username', 'ASC');
                },
            ])
            ->add('save', SubmitType::class, ['label' => 'Reactivate team']);
    }
}
