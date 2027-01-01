<?php

declare(strict_types=1);

namespace App\Form\Type;

use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Form\Autocomplete\Recipient;
use App\Repository\UserRepository;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\Autocomplete\Form\BaseEntityAutocompleteType;

/**
 * The player picker for match participants: chips plus a search field
 * (docs/design/daylight.md#pickers). The page only carries the chosen players;
 * suggestions come from /autocomplete/player
 * (App\Form\Autocomplete\PlayerAutocompleter) while the user types, the members
 * of the side's team first. Only active players can be found and submitted,
 * and those in "stored", who stay on the match they played. Message recipients
 * use RecipientAutocompleteType (players and teams in one field).
 */
final class PlayerAutocompleteType extends AbstractType
{
    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'class' => UserEntity::class,
            'choice_label' => 'username',
            'multiple' => true,
            'required' => false,
            // The team whose members come first; picker.js follows the team field beside it.
            'team' => null,
            'stored' => [],
            'query_builder' => static function (Options $options): \Closure {
                $stored = array_map(static fn(UserEntity $player): ?int => $player->id, $options['stored']);

                return static function (UserRepository $repository) use ($stored): QueryBuilder {
                    $players = $repository->createActiveQueryBuilder('player');

                    return $stored === [] ? $players : $players->orWhere('player.id IN (:stored)')->setParameter('stored', $stored);
                };
            },
            'autocomplete_url' => fn(Options $options): string => $this->urlGenerator->generate(
                'ux_autocomplete',
                ['alias' => 'player', ...($options['team'] === null ? [] : ['team' => $options['team']->id])],
            ),
            // The empty field shows the team's members as soon as it has the focus.
            'preload' => 'focus',
            // The meta line of a chip that is already chosen (rendered with the page).
            'choice_attr' => fn(UserEntity $player): array => [
                'data-data' => json_encode(['meta' => Recipient::meta($player, $this->translator)], JSON_THROW_ON_ERROR),
            ],
            'attr' => PickerAttributes::for($this->translator, 'player') + [
                'data-picker-members' => $this->translator->trans('picker.player.other_players_hint'),
                'data-picker-no-team' => $this->translator->trans('picker.player.players_hint'),
                // Every letter counts. The option "min_characters" drops a 0, and the
                // field then asks for three letters in its first search.
                'data-symfony--ux-autocomplete--autocomplete-min-characters-value' => 0,
            ],
        ]);
        $resolver->setAllowedTypes('team', ['null', TeamEntity::class]);
        $resolver->setAllowedTypes('stored', UserEntity::class . '[]');
    }

    public function getParent(): string
    {
        return BaseEntityAutocompleteType::class;
    }
}
