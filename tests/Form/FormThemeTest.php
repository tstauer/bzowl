<?php

declare(strict_types=1);

namespace App\Tests\Form;

use App\Form\Extension\FieldErrorAttributesExtension;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Security\Csrf\CsrfToken;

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

    /** Required is the default and stays unmarked (Daylight "Optional in words"). */
    public function testOnlyAnOptionalFieldSaysSo(): void
    {
        $form = self::getContainer()->get('form.factory')->createNamedBuilder('demo', FormType::class, null, ['csrf_protection' => false])
            ->add('nick', TextType::class)
            ->add('color', TextType::class, ['required' => false])
            ->add('note', TextType::class, ['required' => false, 'label' => false])
            ->add('remove', CheckboxType::class, ['required' => false])
            ->getForm();

        $page = $this->render($form);
        self::assertSame(['Nick', 'Color optional', 'Remove'], $page->filter('label')->each(
            static fn(Crawler $label): string => (string) preg_replace('/\s+/', ' ', trim($label->text())),
        ), 'an unticked box is an answer, not a field left out');
    }

    public function testANestedFormWithoutALabelIsNoGroup(): void
    {
        $page = $this->render($this->submittedForm());

        self::assertCount(0, $page->filter('fieldset'));
        self::assertCount(1, $page->filter('#demo_entry'));
    }

    /** An error of the whole form is the summary on top, not a bare list (Daylight "Refused as a whole"). */
    public function testAnErrorOfTheWholeFormIsTheSummaryWithTheFocus(): void
    {
        $form = $this->submittedForm();
        $form->addError(new FormError('Try again later.'));
        $page = $this->render($form);

        $summary = $page->filter('.alert--error');
        self::assertCount(1, $summary);
        self::assertSame('demo_errors', $summary->attr('id'));
        self::assertSame('1 problem needs your attention', trim($summary->filter('.alert__title')->text()));
        self::assertSame('Try again later.', trim($summary->filter('.alert__body > p')->last()->text()));
        self::assertSame('alert', $summary->filter('.alert__body')->attr('role'));
        self::assertNotNull($summary->attr('autofocus'));
        self::assertCount(0, $page->filter('ul .form-error'));
    }

    /**
     * Beside a field error only the two refusals step back (the next send
     * works anyway); any other error of the whole form stays in the summary,
     * and the field keeps the focus.
     */
    public function testAnotherErrorOfTheWholeFormStaysBesideAFieldError(): void
    {
        $form = $this->submittedForm();
        $form->addError(new FormError('Try again later.'));
        $form->addError(new FormError(FieldErrorAttributesExtension::REFUSED, null, [], null, new CsrfToken('submit', 'x')));
        $form->get('nick')->addError(new FormError('Choose another nick.'));
        $page = $this->render($form);

        $summary = $page->filter('.alert--error');
        // The form's own error, then the field's label and message; the refusal is left out.
        self::assertSame(['2 problems need your attention', 'Try again later.', 'Nick: Choose another nick.'], $summary->filter('p')->each(
            static fn(Crawler $line): string => trim($line->text()),
        ));
        self::assertSame(['demo_errors'], $page->filter('[autofocus]')->each(
            static fn(Crawler $control): string => (string) $control->attr('id'),
        ));
    }

    public function testAFieldsErrorHasTheSymbolOfTheSummary(): void
    {
        $form = $this->submittedForm();
        $form->get('nick')->addError(new FormError('Choose another nick.'));
        $error = $this->render($form)->filter('li.form-error');

        self::assertSame('Choose another nick.', trim($error->text()));
        self::assertCount(1, $error->filter('svg.form-error__icon[aria-hidden="true"]'));
    }

    /**
     * Each field error is a link to its control, named by the field's label;
     * a field without a label gives its message alone.
     */
    public function testTheSummaryLinksEachFieldErrorToItsControl(): void
    {
        $form = $this->submittedForm();
        $form->get('nick')->addError(new FormError('Choose another nick.'));
        $form->get('entry')->get('note')->addError(new FormError('Write a note.'));
        $page = $this->render($form);

        $links = $page->filter('.alert--error a');
        self::assertSame('2 problems need your attention', trim($page->filter('.alert__title')->text()));
        self::assertSame(['Nick: Choose another nick.', 'Note: Write a note.'], $links->each(static fn(Crawler $a): string => trim($a->text())));
        self::assertSame(['#demo_nick', '#demo_entry_note'], $links->extract(['href']));
    }

    /** The summary names a field as its label does: none, or untranslated. */
    public function testAFieldWithoutALabelGivesItsMessageAloneAndAnUntranslatedLabelStaysAsWritten(): void
    {
        $form = static::getContainer()->get('form.factory')
            ->createNamedBuilder('demo', FormType::class, null, ['csrf_protection' => false])
            ->add('nick', TextType::class, ['label' => false, 'required' => false])
            ->add('code', TextType::class, ['label' => 'Code %n%', 'translation_domain' => false, 'required' => false])
            ->getForm();
        $form->submit(['nick' => 'x', 'code' => 'y']);
        $form->get('nick')->addError(new FormError('Choose another nick.'));
        $form->get('code')->addError(new FormError('Check the code.'));

        self::assertSame(['Choose another nick.', 'Code %n%: Check the code.'], $this->render($form)->filter('.alert--error a')->each(
            static fn(Crawler $a): string => trim($a->text()),
        ));
    }

    public function testTheSameMessageTwiceIsOneProblem(): void
    {
        $form = $this->submittedForm();
        $form->addError(new FormError(FieldErrorAttributesExtension::REFUSED));
        $form->addError(new FormError(FieldErrorAttributesExtension::REFUSED, null, [], null, new CsrfToken('submit', 'x')));
        $page = $this->render($form);

        self::assertSame('1 problem needs your attention', trim($page->filter('.alert__title')->text()));
        self::assertCount(2, $page->filter('.alert__body > p'));
    }

    public function testTwoOtherErrorsOfTheWholeFormAreTwoProblems(): void
    {
        $form = $this->submittedForm();
        $form->addError(new FormError('Try again later.'));
        $form->addError(new FormError('Ask an admin.'));
        $page = $this->render($form);

        self::assertSame('2 problems need your attention', trim($page->filter('.alert__title')->text()));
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
