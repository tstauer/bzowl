<?php

namespace App\Form\Type;

use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class TeamEditType extends AbstractType
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => TeamEntity::class,
        ]);
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('name', TextType::class, [
            'attr' => ['maxlength' => 100],
        ]);

        /** @var TeamEntity|null $team */
        $team = $options['data'] ?? null;
        if ($team !== null && $team->id !== null) {
            $builder->add('owner', EntityType::class, [
                'class' => UserEntity::class,
                'choice_label' => 'username',
                'query_builder' => function (EntityRepository $er) use ($team) {
                    return $er->createQueryBuilder('u')
                        ->where('u.team = :team')
                        ->setParameter('team', $team)
                        ->orderBy('u.username', 'ASC');
                },
            ]);
        }

        $builder
            ->add('logoUrl', UrlType::class, ['default_protocol' => 'https', 'required' => false])
            ->add('isPubliclyJoinable', CheckboxType::class)
            ->add('rawDescription', TextareaType::class, [
                'attr' => ['maxlength' => 5000],
                'help' => 'Markdown formatting is supported: **bold**, *italic*, `code`, lists, headings, blockquotes, and images.',
            ]);
    }
}
