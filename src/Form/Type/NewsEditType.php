<?php

declare(strict_types=1);

namespace App\Form\Type;

use App\Entity\NewsEntity;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;

final class NewsEditType extends AbstractType
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => NewsEntity::class,
            'allow_author_override' => false,
            // For the new-entry form only: an edit sent twice changes nothing more.
            'with_submission_key' => false,
        ]);
        $resolver->setAllowedTypes('allow_author_override', 'bool');
        $resolver->setAllowedTypes('with_submission_key', 'bool');
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if ($options['with_submission_key']) {
            SubmissionKeyType::addTo($builder);
        }

        $builder
            ->add('title', TextType::class, [
                'attr' => ['maxlength' => 256],
                'constraints' => [new NotBlank()],
            ])
            ->add('rawContent', TextareaType::class, [
                'attr' => ['rows' => 12],
                // The newest entry shows in full on the home page, images too.
                'help' => 'Markdown formatting is supported: **bold**, *italic*, lists, headings, links, and images. Describe every image for people who cannot see it: ![What the image shows](https://…).',
                'constraints' => [new NotBlank()],
            ]);

        if ($options['allow_author_override']) {
            $builder->add('authorOverride', TextType::class, [
                'required' => false,
                'attr' => ['maxlength' => 255],
            ]);
        }
    }
}
