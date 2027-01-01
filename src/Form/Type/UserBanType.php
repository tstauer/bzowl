<?php

declare(strict_types=1);

namespace App\Form\Type;

use App\Enum\BanLengthEnum;
use DateTimeImmutable;
use DateTimeZone;
use Psr\Clock\ClockInterface;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Banning a player from league matches (design: ban mock-ups, page "ban
 * form"): the reason, public, and how long. The last day counts only with
 * "Until a date"; the other lengths count from now.
 */
final class UserBanType extends AbstractType
{
    public const int REASON_MAX = 500;

    public function __construct(
        private readonly ClockInterface $clock,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('reason', TextareaType::class, [
                'label' => 'ban.label.reason',
                'help' => 'ban.help.reason',
                'help_translation_parameters' => ['max' => self::REASON_MAX],
                'empty_data' => '',
                'attr' => ['maxlength' => self::REASON_MAX, 'rows' => 3],
                'constraints' => [
                    new NotBlank(message: 'Give a reason.'),
                    new Length(max: self::REASON_MAX, maxMessage: 'Shorten the reason to {{ limit }} characters.'),
                ],
            ])
            ->add('length', EnumType::class, [
                'class' => BanLengthEnum::class,
                'label' => 'ban.label.length',
                'expanded' => true,
                'placeholder' => false,
                'choice_label' => static fn(BanLengthEnum $length): string => 'ban.length.' . $length->value,
                'constraints' => [new NotBlank(message: 'Choose how long.')],
            ])
            ->add('lastDay', DateType::class, [
                'label' => 'ban.label.last_day',
                'help' => 'ban.help.last_day',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                // The day as written; the ban ends when it is over in UTC.
                'model_timezone' => 'UTC',
                'view_timezone' => 'UTC',
                'required' => false,
                'attr' => ['min' => $this->today()->format('Y-m-d')],
            ]);

        // Only "Until a date" asks for the day, so the check sits here.
        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event): void {
            $form = $event->getForm();
            if ($form->get('length')->getData() !== BanLengthEnum::UNTIL_DATE) {
                return;
            }

            $lastDay = $form->get('lastDay')->getData();
            if (!$lastDay instanceof DateTimeImmutable) {
                $form->get('lastDay')->addError(new FormError('Choose the last day.'));
            } elseif ($lastDay->format('Y-m-d') < $this->today()->format('Y-m-d')) {
                $form->get('lastDay')->addError(new FormError(sprintf(
                    'It cannot be before today, %s.',
                    $this->today()->format('j M Y'),
                )));
            } elseif ($lastDay->format('Y') > 9998) {
                // The ban ends a day later, which the database cannot hold.
                $form->get('lastDay')->addError(new FormError('That is too far ahead. Choose “No end” instead.'));
            }
        });
    }

    private function today(): DateTimeImmutable
    {
        return $this->clock->now()->setTimezone(new DateTimeZone('UTC'));
    }
}
