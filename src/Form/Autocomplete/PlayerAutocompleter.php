<?php

declare(strict_types=1);

namespace App\Form\Autocomplete;

use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use App\Repository\TeamRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\Autocomplete\AutocompleteResults;
use Symfony\UX\Autocomplete\AutocompleterInterface;

/**
 * The suggestions of a match side's player picker (/autocomplete/player).
 * With ?team=<id> the members of that team come first, then everyone else;
 * an empty field shows the members alone. Only active players. Their callsign
 * and team are public anyway (player list); the endpoint still only answers
 * the people who fill in such a form.
 */
#[AutoconfigureTag('ux.autocompleter', ['alias' => 'player'])]
final readonly class PlayerAutocompleter implements AutocompleterInterface
{
    public const MAX_RESULTS = 10;
    // Two groups: few enough of each that the second is not far down on a phone.
    private const MAX_PER_GROUP = 5;
    // Tom Select shows no more than this at once.
    private const MAX_MEMBERS = 50;

    public function __construct(
        private UserRepository $userRepository,
        private TeamRepository $teamRepository,
        private TranslatorInterface $translator,
        private RequestStack $requestStack,
    ) {
    }

    public function fetchResults(string $query, int $page): AutocompleteResults
    {
        $team = $this->team();
        $empty = trim($query) === '';
        // One page is enough, typing more narrows the list down.
        if ($page > 1 || ($empty && $team === null)) {
            return new AutocompleteResults([], false);
        }
        if ($team === null) {
            return new AutocompleteResults($this->find($this->players(), $query, self::MAX_RESULTS), false);
        }

        $members = $this->players()->andWhere('player.team = :team')->setParameter('team', $team);
        $found = $this->find($members, $query, $empty ? self::MAX_MEMBERS : self::MAX_PER_GROUP, 'members');
        if (!$empty) {
            $others = $this->players()->andWhere('player.team IS NULL OR player.team != :team')->setParameter('team', $team);
            $found = [...$found, ...$this->find($others, $query, self::MAX_PER_GROUP, 'others')];
        }

        return new AutocompleteResults($found, false, [
            ['value' => 'members', 'label' => $this->translator->trans('picker.group.members', ['team' => $team->name])],
            ['value' => 'others', 'label' => $this->translator->trans('picker.group.other_players')],
        ]);
    }

    public function isGranted(Security $security): bool
    {
        return $security->isGranted(PermissionEnum::MATCH_CREATE->value)
            || $security->isGranted(PermissionEnum::MATCH_EDIT->value);
    }

    private function team(): ?TeamEntity
    {
        $id = $this->requestStack->getCurrentRequest()?->query->all()['team'] ?? null;

        return is_string($id) && ctype_digit($id) ? $this->teamRepository->find((int) $id) : null;
    }

    private function players(): QueryBuilder
    {
        return $this->userRepository->createActiveQueryBuilder('player');
    }

    /** @return list<array<string, string>> */
    private function find(QueryBuilder $players, string $query, int $max, ?string $group = null): array
    {
        (new NameSearchFilter('username', $max))($players, $query);

        return array_map(fn(UserEntity $player): array => [
            'value' => (string) $player->id,
            'text' => (string) $player->username,
            'meta' => Recipient::meta($player, $this->translator),
            // Tom Select sorts each option into the group named here.
            ...($group === null ? [] : ['group_by' => $group]),
        ], $players->getQuery()->getResult());
    }
}
