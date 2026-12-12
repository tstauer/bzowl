<?php

declare(strict_types=1);

namespace App\Form\Type;

use App\Entity\MatchEntity;
use App\Entity\MatchResultEntity;
use App\Enum\MatchTypeEnum;
use DateInterval;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Constraints\Count;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

final class MatchEditType extends AbstractType
{
    public const MIN_TEAMS = 2;
    private const MAX_TEAMS = 2;
    private const DURATIONS = [15, 20, 30, 45];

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

        $builder
            ->add('timestamp', DateTimeType::class, [
                'widget' => 'single_text',
                // Referees enter the league time, UTC – pinned here so the stored
                // moment never depends on the server's default time zone.
                'model_timezone' => 'UTC',
                'view_timezone' => 'UTC',
                'label' => 'match.label.date_time_utc',
                'label_html' => true,
                'constraints' => [
                    new NotBlank(),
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
                'attr' => [
                    'data-collection-min-value' => self::MIN_TEAMS,
                    'data-collection-max-value' => self::MAX_TEAMS,
                ],
                'constraints' => [
                    new Count(
                        min: self::MIN_TEAMS,
                        max: self::MAX_TEAMS,
                        exactMessage: 'A match must have exactly {{ limit }} teams.'
                    ),
                    new Callback(self::validateTeamsDiffer(...)),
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
     * A team plays a match at most once. Every row starts on the first team, so one
     * early click would store a team against itself and rate it. Each repeat gets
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
}
