<?php

declare(strict_types=1);

namespace App\Form\Autocomplete;

use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use App\Repository\TeamRepository;
use App\Repository\UserRepository;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\Autocomplete\AutocompleteResults;
use Symfony\UX\Autocomplete\AutocompleterInterface;

/**
 * The suggestions of the "To" picker (/autocomplete/recipient): matching
 * players and teams in one answer, as two groups, "Players" first. Each group
 * is ranked on its own: exact name, then names that start with the text, then
 * the rest. Only who can receive the message: active players other than the
 * sender, and teams that are not deactivated and have members.
 */
#[AutoconfigureTag('ux.autocompleter', ['alias' => 'recipient'])]
final readonly class RecipientAutocompleter implements AutocompleterInterface
{
    // Few enough that both groups fit on a phone screen without scrolling;
    // typing more narrows the list down.
    public const MAX_PLAYERS = 5;
    public const MAX_TEAMS = 3;

    public function __construct(
        private UserRepository $userRepository,
        private TeamRepository $teamRepository,
        private TranslatorInterface $translator,
        private Security $security,
    ) {
    }

    public function fetchResults(string $query, int $page): AutocompleteResults
    {
        // Nothing to suggest before the first letter; one page is enough,
        // typing more narrows the list down.
        if (trim($query) === '' || $page > 1) {
            return new AutocompleteResults([], false);
        }

        $sender = $this->security->getUser();
        $players = $this->userRepository->createRecipientQueryBuilder($sender instanceof UserEntity ? $sender : null, 'player');
        (new NameSearchFilter('username', self::MAX_PLAYERS))($players, $query);

        $teams = $this->teamRepository->createRecipientQueryBuilder('team');
        (new NameSearchFilter('name', self::MAX_TEAMS))($teams, $query);

        $results = [];
        foreach ([...$players->getQuery()->getResult(), ...$teams->getQuery()->getResult()] as $recipient) {
            $results[] = $this->result($recipient);
        }

        return new AutocompleteResults($results, false, [
            ['value' => Recipient::KIND_PLAYER, 'label' => $this->translator->trans('picker.group.players')],
            ['value' => Recipient::KIND_TEAM, 'label' => $this->translator->trans('picker.group.teams')],
        ]);
    }

    public function isGranted(Security $security): bool
    {
        return $security->isGranted(PermissionEnum::MESSAGE_CREATE->value);
    }

    /**
     * @return array<string, string>
     */
    private function result(UserEntity|TeamEntity $recipient): array
    {
        return [
            'value' => Recipient::value($recipient),
            'text' => Recipient::name($recipient),
            'kind' => Recipient::kind($recipient),
            'meta' => Recipient::meta($recipient, $this->translator),
            // Tom Select sorts each option into the group named here.
            'group_by' => Recipient::kind($recipient),
        ];
    }
}
