<?php

declare(strict_types=1);

namespace App\Form\Type;

use App\Entity\NewsEntity;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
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
                'label' => 'news.label.title',
                // Blank: for the entity a text, so the message stands at the field.
                'empty_data' => '',
                'attr' => ['maxlength' => 256],
                'constraints' => [
                    new NotBlank(message: 'Enter a title.'),
                    new Length(max: 256, maxMessage: 'Shorten the title to {{ limit }} characters.'),
                ],
            ])
            ->add('rawContent', TextareaType::class, [
                'label' => 'news.label.text',
                'empty_data' => '',
                'attr' => ['rows' => 12],
                // No images: the sanitizer removes them (app.news_content).
                'help' => 'Markdown formatting is supported: **bold**, *italic*, lists, headings, and links.',
                'constraints' => [new NotBlank(message: 'Write the text.')],
            ]);

        if ($options['allow_author_override']) {
            $builder->add('authorOverride', TextType::class, [
                'label' => 'news.label.author',
                'help' => 'news.help.author',
                'required' => false,
                'attr' => ['maxlength' => 255],
                'constraints' => [new Length(max: 255, maxMessage: 'Shorten the name to {{ limit }} characters.')],
            ]);
        }
    }
}
