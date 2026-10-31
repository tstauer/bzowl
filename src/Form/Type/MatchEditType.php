<?php

declare(strict_types=1);

namespace App\Form\Type;

use App\Entity\MatchEntity;
use App\Entity\MatchResultEntity;
use App\Enum\MatchTypeEnum;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\DateIntervalType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Constraints\Count;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

final class MatchEditType extends AbstractType
{
    public const MIN_TEAMS = 2;
    private const MAX_TEAMS = 2;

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

        $builder
            ->add('timestamp', DateTimeType::class, [
                'widget' => 'single_text',
                // Referees enter the league time, UTC – pinned here so the stored
                // moment never depends on the server's default time zone.
                'model_timezone' => 'UTC',
                'view_timezone' => 'UTC',
                'label' => 'match.label.date_time_utc',
                'help' => 'match.help.date_time_utc',
                'constraints' => [
                    new NotBlank(),
                ],
            ])
            ->add('duration', DateIntervalType::class, [
                'label' => 'Duration',
                'widget' => 'choice',
                'minutes' => ['15 minutes' => 15, '30 minutes' => 30],
                'with_years' => false,
                'with_months' => false,
                'with_days' => false,
                'with_minutes' => true,
                'with_seconds' => false,
                'labels' => ['minutes' => false],
                'constraints' => [
                    new NotBlank(),
                ],
            ])
            ->add('type', EnumType::class, [
                'class' => MatchTypeEnum::class,
                'label' => 'match.label.type',
                'choice_label' => static fn(MatchTypeEnum $choice): string => 'match.type.' . $choice->value,
                'expanded' => true,
                'help' => 'match.help.type',
            ])
            ->add('results', CollectionType::class, [
                'entry_type' => MatchResultType::class,
                'entry_options' => ['label' => false],
                'allow_add' => true,
                'allow_delete' => true,
                'by_reference' => false,
                'label' => 'Teams & Scores',
                'prototype' => true,
                // The count error belongs to the teams: the page shows it at the end
                // of their group. Passed up, it reached a part the page never shows.
                'error_bubbling' => false,
                'attr' => [
                    'class' => 'match-results-collection',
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
