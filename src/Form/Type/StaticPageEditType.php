<?php

declare(strict_types=1);

namespace App\Form\Type;

use App\Service\StaticPageRenderer;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/** The text of a page the league writes itself (App\Controller\StaticPageController). */
final class StaticPageEditType extends AbstractType
{
    public function __construct(private readonly StaticPageRenderer $renderer)
    {
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'is_home' => false,
            // The text on the page has no Markdown: an empty save would only delete it.
            'is_old_text' => false,
            'attr' => [
                'class' => 'sectioned-form',
                // Our message at the field, not the browser's.
                'novalidate' => 'novalidate',
                // Else Safari's Back restores the typed text beside a fresh
                // openedNumber, and the save passes the check for other admins.
                'autocomplete' => 'off',
            ],
        ]);
        $resolver->setAllowedTypes('is_home', 'bool');
        $resolver->setAllowedTypes('is_old_text', 'bool');
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('rawContent', TextareaType::class, [
                'label' => 'static_page.label.text',
                'help' => match (true) {
                    $options['is_old_text'] => 'static_page.help.markdown',
                    $options['is_home'] => 'static_page.help.home',
                    default => 'static_page.help.page',
                },
                'required' => $options['is_old_text'],
                'empty_data' => '',
                'attr' => ['rows' => $options['is_home'] ? 8 : 20],
                'constraints' => $options['is_old_text'] ? [new Callback($this->refuseNothing(...))] : [],
            ])
            // The version the admin started from (StaticPagesService::save()).
            ->add('openedNumber', HiddenType::class);
    }

    private function refuseNothing(string $markdown, ExecutionContextInterface $context): void
    {
        if ($this->renderer->render($markdown) === '') {
            $context->addViolation('Write the new text first. The old one stays on the page until then.');
        }
    }
}
