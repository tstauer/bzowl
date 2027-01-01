<?php

declare(strict_types=1);

namespace App\Form\Type;

use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use App\Enum\UserStatusEnum;
use LogicException;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\CountryType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\TimezoneType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\File;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

final class UserEditType extends AbstractType
{
    public function __construct(
        private readonly Security $security
    ) {
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => UserEntity::class,
            'constraints' => [
                // Deleted players keep their name, so it is taken too.
                new UniqueEntity(fields: ['username'], message: '{{ value }} is already taken. Choose another name.'),
            ],
        ]);
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $editedUser = $options['data'] instanceof UserEntity ? $options['data'] : null;
        if ($editedUser === null) {
            throw new LogicException('Edited user must be set.');
        }

        // Without the field, a posted username makes the form invalid ("extra fields").
        if ($this->security->isGranted(PermissionEnum::USER_RENAME->value, $editedUser)) {
            $builder->add('username', TextType::class, [
                'label' => 'profile.label.username',
                'help' => 'profile.help.username',
                'attr' => [
                    'maxlength' => UserEntity::USERNAME_MAX_LENGTH,
                    // A phone's keyboard leaves the name as it is typed.
                    'autocapitalize' => 'none',
                    'autocorrect' => 'off',
                    'spellcheck' => 'false',
                ],
                // An empty name reaches the checks, not the database.
                'empty_data' => '',
                'constraints' => [
                    new NotBlank(message: 'A player needs a username.'),
                    new Length(
                        max: UserEntity::USERNAME_MAX_LENGTH,
                        maxMessage: 'A username can have at most {{ limit }} characters (this one has {{ value_length }}).',
                    ),
                ],
            ]);
        }

        $allowedStatuses = $this->getAllowedStatuses($editedUser);
        if ($allowedStatuses !== []) {
            $builder->add('status', EnumType::class, [
                'class' => UserStatusEnum::class,
                'label' => 'profile.label.status',
                'help' => 'profile.help.status',
                'choices' => $allowedStatuses,
                'choice_label' => static fn (UserStatusEnum $status): string => 'profile.status.' . $status->value,
            ]);
        }

        $builder->add('country', CountryType::class, [
            'required' => false,
            'label' => 'player.label.country',
            'help' => 'profile.help.country',
            // The empty choice stores NULL. Its text ("Here be dragons", as on
            // the legacy site) lives in the translations, so it can be changed.
            'placeholder' => 'player.label.no_country',
        ]);
        $builder->add('timezone', TimezoneType::class, [
            'required' => false,
            'label' => 'profile.label.timezone',
            'help' => 'profile.help.timezone',
        ]);
        $builder->add('description', TextareaType::class, [
            'required' => false,
            'label' => 'profile.label.description',
            'help' => 'profile.help.description',
            'attr' => ['rows' => 6],
            'empty_data' => '',
        ]);

        $builder->add('avatar', FileType::class, [
            'label' => 'profile.label.avatar',
            'help' => 'profile.help.avatar',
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
                )
            ],
        ]);

        $builder->add('removeAvatar', CheckboxType::class, [
            'label' => 'profile.label.remove_avatar',
            'mapped' => false,
            'required' => false,
        ]);

        if ($this->security->isGranted(PermissionEnum::USER_ADMIN_COMMENTS->value, $editedUser)) {
            $builder->add('adminComments', TextareaType::class, [
                'label' => 'profile.label.admin_comments',
                'help' => 'profile.help.admin_comments',
                'required' => false,
                'attr' => ['rows' => 6],
                'empty_data' => '',
            ]);
        }
    }

    /**
     * Never "Deleted" as a new status: deleting has its own page, which asks
     * first (UserController::delete()).
     *
     * @return list<UserStatusEnum>
     */
    private function getAllowedStatuses(UserEntity $editedUser): array
    {
        $allowedStatuses = array_values(array_filter(
            [UserStatusEnum::ACTIVE, UserStatusEnum::LOGIN_DISABLED],
            fn (UserStatusEnum $status): bool => $this->security->isGranted($status->requiredPermission()->value, $editedUser),
        ));

        // The current status is always a choice. Without it the browser picks
        // the first one, and saving the form would change it unasked.
        if ($allowedStatuses !== [] && !in_array($editedUser->status, $allowedStatuses, true)) {
            $allowedStatuses[] = $editedUser->status;
        }

        return $allowedStatuses;
    }
}
