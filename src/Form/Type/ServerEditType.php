<?php

declare(strict_types=1);

namespace App\Form\Type;

use App\Entity\ServerEntity;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\Constraints\Range;

final class ServerEditType extends AbstractType
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ServerEntity::class,
        ]);
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        // Blank: for the entity a text, so the message stands at the field.
        $text = static fn(int $maxLength, string $message): array => [
            'empty_data' => '',
            'attr' => ['maxlength' => $maxLength],
            'constraints' => [new NotBlank(message: $message)],
        ];
        $portMessage = 'Use a number from 1 to 65535.';

        $builder
            ->add('name', TextType::class, $text(100, 'Enter a name.'))
            ->add('owner', TextType::class, $text(180, 'Enter the owner.'))
            ->add('host', TextType::class, $text(255, 'Enter the host.'))
            ->add('port', IntegerType::class, [
                'attr' => ['min' => 1, 'max' => 65535],
                'invalid_message' => $portMessage,
                'constraints' => [new NotNull(message: $portMessage), new Range(notInRangeMessage: $portMessage, min: 1, max: 65535)],
                // The entity takes no port that is missing or below zero: the form refuses it first.
                'setter' => static function (ServerEntity $server, ?int $port): void {
                    if ($port !== null && $port > 0) {
                        $server->port = $port;
                    }
                },
            ]);
    }
}
