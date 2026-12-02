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
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\File;
use Symfony\Component\Validator\Constraints\NotNull;

final class TeamEditType extends AbstractType
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => TeamEntity::class,
            'constraints' => [TeamNameType::takenName()],
        ]);
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('name', TeamNameType::class);

        /** @var TeamEntity $team */
        $team = $options['data'];
        // handing over the captaincy: a team always keeps a captain from its roster
        $builder->add('owner', EntityType::class, [
            'label' => 'team.label.captain',
            'help' => 'The previous captain stays on the team as a member.',
            // The invitation notice links here; the whole field, so the label shows too.
            'row_attr' => ['id' => 'captain-field'],
            'class' => UserEntity::class,
            'choice_label' => 'username',
            'constraints' => [
                new NotNull(message: 'A team must have a captain.'),
            ],
            'query_builder' => function (EntityRepository $er) use ($team) {
                return $er->createQueryBuilder('u')
                    ->where('u.team = :team')
                    ->setParameter('team', $team)
                    ->orderBy('u.username', 'ASC');
            },
        ]);

        $builder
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
            ->add('removeAvatar', CheckboxType::class, [
                'label' => 'Remove current avatar',
                'mapped' => false,
                'required' => false,
            ])
            ->add('isPubliclyJoinable', CheckboxType::class)
            ->add('rawDescription', TextareaType::class, [
                'attr' => ['maxlength' => 5000],
                'required' => false,
                'empty_data' => '',
                // As the reference's team edit page; no pictures (app.team_description drops them).
                'help' => 'Up to 5,000 characters. Markdown works: **bold**, *italic*, lists, ### headings, > quotes, links.',
            ]);
    }
}
