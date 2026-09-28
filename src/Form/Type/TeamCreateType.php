<?php

declare(strict_types=1);

namespace App\Form\Type;

use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\File;

final class TeamCreateType extends AbstractType
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => TeamEntity::class,
        ]);
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'attr' => ['maxlength' => 100],
            ])
            ->add('owner', EntityType::class, [
                'class' => UserEntity::class,
                'choice_label' => 'username',
                'placeholder' => 'Select a captain',
                'query_builder' => function (EntityRepository $er) {
                    return $er->createQueryBuilder('u')
                        ->where('u.team IS NULL')
                        ->orderBy('u.username', 'ASC');
                },
            ])
            ->add('logoUrl', UrlType::class, ['default_protocol' => 'https', 'required' => false])
            ->add('avatar', FileType::class, [
                'label' => 'Avatar Image',
                'mapped' => false,
                'required' => false,
                'constraints' => [
                    new File(
                        maxSize: '2M',
                        mimeTypes: [
                            'image/jpeg',
                            'image/png',
                            'image/webp',
                        ],
                        mimeTypesMessage: 'Please upload a valid image (JPEG, PNG, WEBP)',
                    ),
                ],
            ])
            ->add('isPubliclyJoinable', CheckboxType::class)
            ->add('rawDescription', TextareaType::class, [
                'attr' => ['maxlength' => 5000],
                'required' => false,
                'empty_data' => '',
                'help' => 'Markdown formatting is supported: **bold**, *italic*, `code`, lists, headings, blockquotes, and images.',
            ]);
    }
}
