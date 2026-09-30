<?php

declare(strict_types=1);

namespace App\Form\Autocomplete;

use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Repository\TeamRepository;
use App\Repository\UserRepository;
use Symfony\Component\Form\ChoiceList\ArrayChoiceList;
use Symfony\Component\Form\ChoiceList\ChoiceListInterface;
use Symfony\Component\Form\ChoiceList\Loader\ChoiceLoaderInterface;

/**
 * Turns the submitted "player:12" / "team:3" values back into players and
 * teams. Only what was chosen is loaded, never the whole league. Anything that
 * cannot receive the message (unknown ids, inactive players, the sender,
 * deactivated or empty teams) is not a valid choice, so the form rejects it.
 */
final readonly class RecipientChoiceLoader implements ChoiceLoaderInterface
{
    public function __construct(
        private UserRepository $userRepository,
        private TeamRepository $teamRepository,
        private ?UserEntity $sender,
    ) {
    }

    public function loadChoiceList(?callable $value = null): ChoiceListInterface
    {
        // Wrapped in a LazyChoiceLoader: the full list is never asked for.
        return new ArrayChoiceList([], $value);
    }

    /**
     * @return list<UserEntity|TeamEntity>
     */
    public function loadChoicesForValues(array $values, ?callable $value = null): array
    {
        $ids = [Recipient::KIND_PLAYER => [], Recipient::KIND_TEAM => []];
        foreach ($values as $submitted) {
            $parsed = Recipient::parse((string) $submitted);
            if ($parsed !== null) {
                $ids[$parsed[0]][] = $parsed[1];
            }
        }

        $found = [];
        foreach ([
            ...$this->userRepository->findRecipientsByIds($ids[Recipient::KIND_PLAYER], $this->sender),
            ...$this->teamRepository->findRecipientsByIds($ids[Recipient::KIND_TEAM]),
        ] as $recipient) {
            $found[Recipient::value($recipient)] = $recipient;
        }

        // In the order they were chosen.
        $choices = [];
        foreach ($values as $submitted) {
            if (isset($found[$submitted])) {
                $choices[] = $found[$submitted];
            }
        }

        return $choices;
    }

    /**
     * @return list<string>
     */
    public function loadValuesForChoices(array $choices, ?callable $value = null): array
    {
        return array_values(array_map(
            static fn(UserEntity|TeamEntity $recipient): string => Recipient::value($recipient),
            array_filter($choices, static fn(mixed $choice): bool => $choice instanceof UserEntity || $choice instanceof TeamEntity),
        ));
    }
}
