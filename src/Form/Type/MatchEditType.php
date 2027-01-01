<?php

declare(strict_types=1);

namespace App\Form\Type;

use App\Entity\MatchEntity;
use App\Entity\MatchResultEntity;
use App\Entity\ServerEntity;
use App\Enum\MatchTypeEnum;
use App\Repository\ServerRepository;
use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\ORM\QueryBuilder;
use InvalidArgumentException;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Constraints\Count;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

final class MatchEditType extends AbstractType
{
    public const MIN_TEAMS = 2;
    private const DURATIONS = [15, 20, 30, 45];

    /**
     * @param int|null $maxTeams the most teams a match may have (match.max_teams);
     *                           null for no limit
     */
    public function __construct(
        private readonly ?int $maxTeams = null,
    ) {
        if ($maxTeams !== null && $maxTeams < self::MIN_TEAMS) {
            throw new InvalidArgumentException(sprintf('match.max_teams must be empty or at least %d, %d given.', self::MIN_TEAMS, $maxTeams));
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => MatchEntity::class,
            // For the new-match form only: an edit sent twice changes nothing more.
            'with_submission_key' => false,
        ]);
        $resolver->setAllowedTypes('with_submission_key', 'bool');
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if ($options['with_submission_key']) {
            SubmissionKeyType::addTo($builder);
        }

        $match = $builder->getData();
        $played = $match instanceof MatchEntity ? $match->duration : null;
        $maxTeams = $this->maxTeams($match);

        $builder
            ->add('timestamp', DateTimeType::class, [
                'widget' => 'single_text',
                // Referees enter the league time, UTC – pinned here so the stored
                // moment never depends on the server's default time zone.
                'model_timezone' => 'UTC',
                'view_timezone' => 'UTC',
                'label' => 'match.label.date_time_utc',
                'label_html' => true,
                // The match takes no missing date: the form refuses it first. The
                // same minute is no change to a stored match: it would drop the
                // seconds a game server reported and name a last editor.
                'setter' => static function (MatchEntity $match, ?DateTimeInterface $timestamp): void {
                    if ($timestamp !== null && ($match->id === null || intdiv($timestamp->getTimestamp(), 60) !== intdiv($match->timestamp->getTimestamp(), 60))) {
                        $match->timestamp = DateTimeImmutable::createFromInterface($timestamp);
                    }
                },
                'constraints' => [
                    new NotBlank(message: 'Enter the date and time.'),
                ],
            ])
            ->add('duration', ChoiceType::class, [
                'label' => 'Duration',
                'choices' => $this->durations($played),
                'choice_label' => static fn(int $minutes): TranslatableMessage => new TranslatableMessage('match.label.duration_minutes', ['count' => $minutes]),
                'constraints' => [
                    new NotBlank(),
                ],
            ])
            ->add('server', EntityType::class, [
                'class' => ServerEntity::class,
                'label' => 'match.label.server_field',
                'required' => false,
                'placeholder' => 'match.label.not_known',
                'choice_label' => 'name',
                'choice_translation_domain' => false,
                'query_builder' => static fn(ServerRepository $servers): QueryBuilder => $servers->createQueryBuilder('s')->orderBy('s.name'),
            ])
            ->add('map', MatchMapType::class)
            ->add('type', EnumType::class, [
                'class' => MatchTypeEnum::class,
                'label' => 'match.label.type',
                'choice_label' => static fn(MatchTypeEnum $choice): string => 'match.type.' . $choice->value,
                'expanded' => true,
                'block_prefix' => 'choice_cards',
                'row_attr' => ['class' => 'form-section'],
                'help' => 'match.help.type',
            ])
            ->add('results', CollectionType::class, [
                'entry_type' => MatchResultType::class,
                'entry_options' => ['label' => false],
                'allow_add' => true,
                'allow_delete' => true,
                'by_reference' => false,
                'label' => 'Teams and scores',
                'label_attr' => ['class' => 'visually-hidden'],
                'prototype' => true,
                // The count error belongs to the teams: the page shows it at the end
                // of their group. Passed up, it reached a part the page never shows.
                'error_bubbling' => false,
                // The limits for the script that adds and removes teams; no
                // maximum without a limit.
                'attr' => ['data-collection-min-value' => self::MIN_TEAMS]
                    + ($maxTeams === null ? [] : ['data-collection-max-value' => $maxTeams]),
                'constraints' => [
                    new Count(
                        min: self::MIN_TEAMS,
                        max: $maxTeams,
                        exactMessage: 'A match must have exactly {{ limit }} teams.',
                        minMessage: 'A match must have at least {{ limit }} teams.',
                        maxMessage: 'A match can have at most {{ limit }} teams.',
                    ),
                    new Callback(self::validateTeamsDiffer(...)),
                    new Callback(self::validateSidesWithoutTeam(...)),
                ],
            ]);

        // Unchanged minutes keep the interval as it is: a server reports seconds too.
        $builder->get('duration')->addModelTransformer(new CallbackTransformer(
            static fn(?DateInterval $duration): ?int => $duration === null ? null : self::minutes($duration),
            static fn(?int $minutes): ?DateInterval => match (true) {
                $minutes === null => null,
                $played !== null && $minutes === self::minutes($played) => $played,
                default => new DateInterval(sprintf('PT%dM', $minutes)),
            },
        ));
    }

    /**
     * The official card says what a match of these sides counts toward
     * (docs/design/daylight.md "Match form"): the sides on the page, so a form
     * sent back with three says so too. The script swaps the text when a side
     * is added, removed, or gets another team.
     */
    public function finishView(FormView $view, FormInterface $form, array $options): void
    {
        $sides = [...$form->get('results')];
        $withoutTeam = array_filter($sides, static fn(FormInterface $side): bool => $side->get('team')->getData() === MatchResultType::NO_TEAM);
        $view['type']->vars['text_parameters'] = ['counts' => self::officialCounts(count($sides), count($withoutTeam))];
        foreach ($view['type']->children as $choice) {
            if ($choice->vars['value'] === MatchTypeEnum::OFFICIAL->value) {
                // Read out when it changes.
                $choice->vars['text_attr'] = ['data-collection-target' => 'countText', 'role' => 'status'];
            }
        }
    }

    /**
     * What an official match counts toward, a case of match.type.official_text.
     * collection_controller.js has the same rule.
     */
    private static function officialCounts(int $sides, int $withoutTeam): string
    {
        return match (true) {
            $withoutTeam === 0 => $sides > self::MIN_TEAMS ? 'season' : 'ratings',
            $withoutTeam === $sides => 'needs_team',
            default => $sides > self::MIN_TEAMS ? 'nothing' : 'players',
        };
    }

    /**
     * The league's limit, but never below the teams a match has: a game server
     * may report more, and correcting its score must not be refused.
     */
    private function maxTeams(mixed $match): ?int
    {
        if ($this->maxTeams === null) {
            return null;
        }

        return max($this->maxTeams, $match instanceof MatchEntity ? $match->results->count() : 0);
    }

    /**
     * The usual lengths and the match's own: servers report any length, and a
     * list without it would save its first entry in its place.
     *
     * @return list<int>
     */
    private function durations(?DateInterval $played): array
    {
        $minutes = array_unique([...self::DURATIONS, ...($played === null ? [] : [self::minutes($played)])]);
        sort($minutes);

        return $minutes;
    }

    private static function minutes(DateInterval $duration): int
    {
        return $duration->h * 60 + $duration->i;
    }

    /**
     * A team plays a match at most once. Each repeat gets
     * the error at its own team field and names the row that has the team already,
     * e.g. "Choose a team other than team 1." for a third row repeating the first.
     *
     * @param iterable<array-key, MatchResultEntity> $results
     */
    public static function validateTeamsDiffer(iterable $results, ExecutionContextInterface $context): void
    {
        /** @var array<int, int> $firstRow team id => the row number (from 1) that chose it first */
        $firstRow = [];
        $row = 0;

        foreach ($results as $key => $result) {
            ++$row;
            $teamId = $result->team?->id;
            if ($teamId === null) {
                continue;
            }

            if (!isset($firstRow[$teamId])) {
                $firstRow[$teamId] = $row;
                continue;
            }

            $context->buildViolation('Choose a team other than team {{ row }}.')
                ->setParameter('{{ row }}', (string) $firstRow[$teamId])
                ->atPath(sprintf('[%s].team', $key))
                ->addViolation();
        }
    }
    /**
     * A side without a league team is known by its color alone, so it needs one,
     * and no other side may have the same. An official match has a league team
     * at least. Read from the fields, not from the results: there a forgotten
     * team looks like none, and it gets "Choose a team." only.
     *
     * @param iterable<array-key, MatchResultEntity> $results
     */
    public static function validateSidesWithoutTeam(iterable $results, ExecutionContextInterface $context): void
    {
        $field = $context->getObject();
        assert($field instanceof FormInterface);

        /** @var array<int, array{bool, string}> $seen row number (from 1) => whether it has no league team, and its color */
        $seen = [];
        $row = $withoutTeam = 0;

        foreach ($field as $key => $side) {
            ++$row;
            $team = $side->get('team')->getData();
            if ($team === null) {
                continue;
            }
            $noTeam = $team === MatchResultType::NO_TEAM;
            $withoutTeam += (int) $noTeam;

            $color = strtolower((string) $side->get('teamColor')->getData());
            if ($color === '') {
                if ($noTeam) {
                    $context->buildViolation('Choose a color: this side has no league team.')
                        ->atPath(sprintf('[%s].teamColor', $key))
                        ->addViolation();
                }
                continue;
            }

            // Two league teams in one color keep their names apart.
            $first = array_find_key($seen, static fn(array $other): bool => $other[1] === $color && ($noTeam || $other[0]));
            if ($first !== null) {
                $context->buildViolation('Choose a color other than team {{ row }}’s.')
                    ->setParameter('{{ row }}', (string) $first)
                    ->atPath(sprintf('[%s].teamColor', $key))
                    ->addViolation();
            }
            $seen[$row] = [$noTeam, $color];
        }

        if ($row > 0 && $withoutTeam === $row && $field->getParent()?->get('type')->getData() === MatchTypeEnum::OFFICIAL) {
            $context->buildViolation('An official match needs at least one league team. Choose one, or make it a fun match.')->addViolation();
        }
    }
}
