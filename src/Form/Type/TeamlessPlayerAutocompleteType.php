<?php

declare(strict_types=1);

namespace App\Form\Type;

use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use App\Form\Autocomplete\NameSearchFilter;
use App\Form\Autocomplete\PlayerAutocompleter;
use App\Repository\UserRepository;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\Autocomplete\Form\AsEntityAutocompleteField;
use Symfony\UX\Autocomplete\Form\BaseEntityAutocompleteType;

/**
 * One active player without a team, for the new captain of a reactivated
 * team: the player picker (docs/design/daylight.md#pickers) with one choice.
 * Only such players can be found and submitted.
 */
#[AsEntityAutocompleteField(alias: 'teamless_player')]
final class TeamlessPlayerAutocompleteType extends AbstractType
{
    public function __construct(
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'class' => UserEntity::class,
            'choice_label' => 'username',
            'multiple' => false,
            'placeholder' => '',
            'query_builder' => static fn(UserRepository $repository): QueryBuilder => $repository->createActiveQueryBuilder('player')
                ->andWhere('player.team IS NULL'),
            'filter_query' => new NameSearchFilter('username', PlayerAutocompleter::MAX_RESULTS),
            'max_results' => PlayerAutocompleter::MAX_RESULTS,
            'min_characters' => 1,
            'preload' => false,
            'security' => static fn(Security $security): bool => $security->isGranted(PermissionEnum::TEAM_REACTIVATE->value),
            'additional_attributes' => fn(UserEntity $player): array => ['meta' => $this->translator->trans('picker.player.no_team')],
            'attr' => PickerAttributes::for($this->translator, 'player'),
        ]);
    }

    public function getParent(): string
    {
        return BaseEntityAutocompleteType::class;
    }
}
