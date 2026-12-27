<?php

declare(strict_types=1);

namespace App\Form\Type;

use App\Dto\MapListEntryViewData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;

/** Which map a name counts as. */
final class MapCountAsType extends AbstractType
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['attr' => ['class' => 'sectioned-form', 'novalidate' => 'novalidate']]);
        $resolver->setRequired(['entry', 'maps']);
        $resolver->setAllowedTypes('entry', MapListEntryViewData::class);
        $resolver->setAllowedTypes('maps', 'string[]');
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('map', ChoiceType::class, [
            'label' => 'map.label.counts_as_field',
            'placeholder' => 'map.label.choose',
            'choices' => $options['maps'],
            'choice_label' => static fn(string $name): string => $name,
            'choice_translation_domain' => false,
            'help' => 'map.help.count_as',
            'help_translation_parameters' => ['count' => $options['entry']->matches],
            'constraints' => [new NotBlank(message: 'Choose a map.')],
        ]);
    }
}
