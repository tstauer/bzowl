<?php

declare(strict_types=1);

namespace App\Form\Type;

use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Form\Autocomplete\Recipient;
use App\Form\Autocomplete\RecipientChoiceLoader;
use App\Repository\TeamRepository;
use App\Repository\UserRepository;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\ChoiceList\Loader\LazyChoiceLoader;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Validator\Constraints\Count;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The "To" picker of a message: players and teams in one field
 * (docs/design/daylight.md#pickers). Its data is a list of UserEntity and
 * TeamEntity; suggestions come from /autocomplete/recipient
 * (App\Form\Autocomplete\RecipientAutocompleter) while the user types.
 */
final class RecipientAutocompleteType extends AbstractType
{
    public function __construct(
        private readonly UserRepository $userRepository,
        private readonly TeamRepository $teamRepository,
        private readonly TranslatorInterface $translator,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly Security $security,
    ) {
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'multiple' => true,
            // A fresh loader per form: it remembers the choices of one request.
            'choice_loader' => fn(Options $options): LazyChoiceLoader => new LazyChoiceLoader(
                new RecipientChoiceLoader($this->userRepository, $this->teamRepository, $this->sender()),
            ),
            'choice_value' => static fn(UserEntity|TeamEntity|null $recipient): ?string => $recipient === null ? null : Recipient::value($recipient),
            'choice_label' => static fn(UserEntity|TeamEntity $recipient): string => Recipient::name($recipient),
            // Kind and meta line of a chip that is already chosen when the
            // page is rendered (a reply, a "Send message" link).
            'choice_attr' => fn(UserEntity|TeamEntity $recipient): array => [
                'data-data' => json_encode([
                    'kind' => Recipient::kind($recipient),
                    'meta' => Recipient::meta($recipient, $this->translator),
                ], JSON_THROW_ON_ERROR),
            ],
            'choice_translation_domain' => false,
            'autocomplete' => true,
            'autocomplete_url' => $this->urlGenerator->generate('ux_autocomplete', ['alias' => 'recipient']),
            // Callsigns can be a single letter; nothing to suggest before it.
            'min_characters' => 1,
            'preload' => false,
            'attr' => PickerAttributes::for($this->translator, 'recipient'),
            // A value that is no longer valid (a team deactivated meanwhile,
            // a forged value) says what to do instead of "invalid choice".
            'invalid_message' => 'Choose each recipient from the suggestions.',
            'constraints' => [
                new Count(min: 1, minMessage: 'Add at least one player or team.'),
            ],
        ]);
    }

    private function sender(): ?UserEntity
    {
        $user = $this->security->getUser();

        return $user instanceof UserEntity ? $user : null;
    }

    public function getParent(): string
    {
        return ChoiceType::class;
    }
}
