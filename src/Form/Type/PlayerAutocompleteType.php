<?php

declare(strict_types=1);

namespace App\Form\Type;

use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use App\Form\Autocomplete\NameSearchFilter;
use App\Repository\UserRepository;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\Autocomplete\Form\AsEntityAutocompleteField;
use Symfony\UX\Autocomplete\Form\BaseEntityAutocompleteType;

/**
 * The player picker for match participants: chips plus a search field
 * (docs/design/daylight.md#pickers). The page only carries the chosen players;
 * suggestions come from the ux-autocomplete endpoint /autocomplete/player while
 * the user types. Only active players can be found and submitted. Message
 * recipients use RecipientAutocompleteType (players and teams in one field).
 */
#[AsEntityAutocompleteField(alias: 'player')]
final class PlayerAutocompleteType extends AbstractType
{
    public const MAX_RESULTS = 10;

    public function __construct(
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'class' => UserEntity::class,
            'choice_label' => 'username',
            'multiple' => true,
            'required' => false,
            'query_builder' => static fn(UserRepository $repository): QueryBuilder => $repository->createActiveQueryBuilder('player'),
            'filter_query' => new NameSearchFilter('username', self::MAX_RESULTS),
            'max_results' => self::MAX_RESULTS,
            // Callsigns can be a single letter.
            'min_characters' => 1,
            // Nothing to suggest before the first letter.
            'preload' => false,
            // Callsign and team are public anyway (player list); the endpoint
            // still only answers the people who fill in such a form.
            'security' => static fn(Security $security): bool => $security->isGranted(PermissionEnum::MATCH_CREATE->value)
                || $security->isGranted(PermissionEnum::MATCH_EDIT->value),
            // The meta line under a suggestion (search results) …
            'additional_attributes' => fn(UserEntity $player): array => ['meta' => $this->teamLine($player)],
            // … and under a chip that is already chosen (rendered with the page).
            'choice_attr' => fn(UserEntity $player): array => [
                'data-data' => json_encode(['meta' => $this->teamLine($player)], JSON_THROW_ON_ERROR),
            ],
            'attr' => PickerAttributes::for($this->translator, 'player'),
        ]);
    }

    public function getParent(): string
    {
        return BaseEntityAutocompleteType::class;
    }

    private function teamLine(UserEntity $player): string
    {
        return $player->team?->name ?? $this->translator->trans('picker.player.no_team');
    }
}
