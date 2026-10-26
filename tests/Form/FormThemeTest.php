<?php

declare(strict_types=1);

namespace App\Tests\Form;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;

/**
 * The shared form theme (templates/form/form_theme.html.twig) ties errors and
 * hints to their fields for every form, also the rows a page test cannot reach
 * easily: a checkbox, a field that brings its own description, and a nested
 * form without a label.
 */
final class FormThemeTest extends KernelTestCase
{
    public function testACheckboxPointsToItsErrorThenItsHint(): void
    {
        $form = $this->submittedForm();
        $form->get('agree')->addError(new FormError('Agree to the rules first.'));
        $page = $this->render($form);

        $box = $page->filter('#demo_agree');
        self::assertSame('true', $box->attr('aria-invalid'));
        self::assertSame('demo_agree_error1 demo_agree_help', $box->attr('aria-describedby'));
        self::assertSame('Agree to the rules first.', $page->filter('#demo_agree_error1')->text());
        self::assertSame('Tick to agree.', $page->filter('#demo_agree_help')->text());
    }

    public function testAFieldsOwnDescriptionIsKeptAfterItsError(): void
    {
        $form = $this->submittedForm();
        $form->get('nick')->addError(new FormError('Choose another nick.'));
        $page = $this->render($form);

        self::assertSame('demo_nick_error1 nick_rules', $page->filter('#demo_nick')->attr('aria-describedby'));
        // The theme's own attributes stay: the field keeps its look.
        self::assertSame('form-input', $page->filter('#demo_nick')->attr('class'));
    }

    public function testAFieldWithSeveralErrorsPointsToEachOfThem(): void
    {
        $form = $this->submittedForm();
        $form->get('nick')->addError(new FormError('Too short.'));
        $form->get('nick')->addError(new FormError('Choose another nick.'));
        $page = $this->render($form);

        self::assertSame('demo_nick_error1 demo_nick_error2 nick_rules', $page->filter('#demo_nick')->attr('aria-describedby'));
    }

    public function testANestedFormWithoutALabelIsNoGroup(): void
    {
        $page = $this->render($this->submittedForm());

        self::assertCount(0, $page->filter('fieldset'));
        self::assertCount(1, $page->filter('#demo_entry'));
    }

    private function submittedForm(): FormInterface
    {
        $form = static::getContainer()->get('form.factory')
            ->createNamedBuilder('demo', FormType::class, null, ['csrf_protection' => false])
            ->add('agree', CheckboxType::class, ['help' => 'Tick to agree.', 'required' => false])
            ->add('nick', TextType::class, ['attr' => ['aria-describedby' => 'nick_rules'], 'required' => false])
            ->add('entry', FormType::class, ['label' => false])
            ->getForm();
        $form->get('entry')->add('note', TextType::class, ['required' => false]);
        $form->submit(['nick' => 'x', 'entry' => ['note' => '']]);

        return $form;
    }

    private function render(FormInterface $form): Crawler
    {
        $html = static::getContainer()->get('twig')
            ->createTemplate('{{ form(form) }}')
            ->render(['form' => $form->createView()]);

        return new Crawler($html);
    }
}
