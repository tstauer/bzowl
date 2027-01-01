<?php

declare(strict_types=1);

namespace App\Form\Type;

use App\Entity\MatchResultEntity;
use App\Entity\TeamEntity;
use App\Repository\TeamRepository;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\ChoiceList\ChoiceList;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\LessThanOrEqual;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\Constraints\PositiveOrZero;
use Symfony\Contracts\Translation\TranslatorInterface;

final class MatchResultType extends AbstractType
{
    /** The answer "No league team"; an empty field is a forgotten one. */
    public const string NO_TEAM = 'none';
    /** The most the database column holds; more ended on an error page. */
    private const int MAX_SCORE = 2_147_483_647;

    public function __construct(
        private readonly TeamRepository $teams,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => MatchResultEntity::class,
        ]);
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            // Not an EntityType: null could not tell "No league team" from "not chosen yet".
            ->add('team', ChoiceType::class, [
                'label' => 'Team',
                'placeholder' => 'match.label.choose_team',
                // Lazy and shared: the teams are read once, however many sides the form has.
                'choice_loader' => ChoiceList::lazy($this, fn(): array => [self::NO_TEAM, ...$this->teams->findAll()]),
                // The id also tells the player search whose members come first (picker.js).
                'choice_value' => static fn(TeamEntity|string|null $team): string => $team instanceof TeamEntity ? (string) $team->id : (string) $team,
                'choice_label' => fn(TeamEntity|string $team): string => $team instanceof TeamEntity ? $team->name : $this->translator->trans('match.label.no_league_team'),
                'choice_translation_domain' => false,
                'getter' => static fn(MatchResultEntity $result): TeamEntity|string|null => $result->team ?? ($result->id === null ? null : self::NO_TEAM),
                'setter' => static function (MatchResultEntity $result, TeamEntity|string|null $team): void {
                    $result->team = $team instanceof TeamEntity ? $team : null;
                },
                'constraints' => [new NotNull(message: 'Choose a team.')],
                // collection_controller.js swaps the official card's text with the choice.
                'attr' => ['data-collection-target' => 'team', 'data-action' => 'change->collection#update'],
            ])
            // A team's match score cannot go below zero in BZFlag (individual
            // player scores can); `min` only guides the browser, the constraint
            // is the server-side rule.
            ->add('score', IntegerType::class, [
                'label' => 'Score',
                // Empty until it is typed: a forgotten score must not be stored as 0.
                'getter' => static fn(MatchResultEntity $result): ?int => $result->id === null ? null : $result->score,
                'setter' => static function (MatchResultEntity $result, ?int $score): void {
                    $result->score = $score ?? $result->score;
                },
                'attr' => ['min' => 0],
                'invalid_message' => 'Use a whole number, such as 4.',
                'constraints' => [
                    new NotNull(message: 'Enter the score.'),
                    new PositiveOrZero(message: 'Use 0 or more.'),
                    new LessThanOrEqual(self::MAX_SCORE, message: 'Use a smaller number.'),
                ],
            ]);

        // PRE_SET_DATA, as these two follow the stored result: its color may be
        // another word, and its players may have left since.
        $builder->addEventListener(FormEvents::PRE_SET_DATA, static function (FormEvent $event): void {
            $result = $event->getData();
            $event->getForm()->add('teamColor', TeamColorType::class, [
                'label' => 'Team color',
                'help' => 'match.help.team_color',
                'required' => false,
                'stored_color' => $result instanceof MatchResultEntity ? $result->teamColor : null,
            ]);
            $event->getForm()->add('participants', PlayerAutocompleteType::class, [
                'label' => 'Players',
                'help' => 'match.help.participants',
                'by_reference' => false,
                'team' => $result instanceof MatchResultEntity ? $result->team : null,
                'stored' => $result instanceof MatchResultEntity ? $result->getParticipants() : [],
            ]);
        });
    }
}
