<?php

declare(strict_types=1);

namespace App\Form\Type;

use App\Enum\MessageKindEnum;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Count;

/** Which private messages a player wants e-mails about, each kind with what it means. */
final class MessageKindsType extends AbstractType
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'class' => MessageKindEnum::class,
            'label' => 'email.title.kinds',
            'choice_label' => static fn(MessageKindEnum $kind): string => 'email.kind.' . $kind->value,
            'expanded' => true,
            'multiple' => true,
            'row_attr' => ['class' => 'form-section'],
            'constraints' => [new Count(min: 1, minMessage: 'Tick at least one, or you would get no e-mails.')],
        ]);
    }

    public function getParent(): string
    {
        return EnumType::class;
    }
}
