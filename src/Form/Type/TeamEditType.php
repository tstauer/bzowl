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
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\File;
use Symfony\Component\Validator\Constraints\Length;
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
            // Everyone involved but whoever changed it: TeamMemberNotificationSubscriber::onCaptainChanged.
            'help' => 'Only members can be captain. The previous captain stays on the team as a member; everyone involved gets a message.',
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
            // No logo link: pictures stay on this site (design/daylight/README.md "Team edit").
            ->add('avatar', FileType::class, [
                'label' => ($team->avatarFilename ?? '') === '' ? 'common.label.add_picture' : 'Replace the picture',
                'help' => 'JPEG, PNG or WEBP, up to 2 MB. Square pictures fit best. Pictures are kept on this site, never loaded from another one.',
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
                        mimeTypesMessage: 'Choose a JPEG, PNG or WEBP picture.',
                    ),
                ],
            ])
            ->add('removeAvatar', CheckboxType::class, [
                'label' => 'Remove the current picture',
                'mapped' => false,
                'required' => false,
            ])
            ->add('isPubliclyJoinable', TeamJoiningType::class)
            ->add('rawDescription', TextareaType::class, [
                'label' => 'About the team',
                'attr' => ['maxlength' => 5000, 'rows' => 12],
                'required' => false,
                'empty_data' => '',
                'constraints' => [new Length(max: 5000, maxMessage: 'Shorten the text to 5,000 characters.')],
                // As the reference's team edit page; no pictures (app.team_description drops them).
                'help' => 'Up to 5,000 characters. Markdown works: **bold**, *italic*, lists, # headings, > quotes, links.',
            ]);
    }
}
