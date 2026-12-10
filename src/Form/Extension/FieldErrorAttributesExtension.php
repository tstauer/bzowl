<?php

declare(strict_types=1);

namespace App\Form\Extension;

use App\Form\Type\SubmissionKeyType;
use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormErrorIterator;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\Security\Csrf\CsrfToken;

/**
 * Daylight's "Errors at the field" and "Refused as a whole", the parts the
 * form theme cannot reach (templates/form/form_theme.html.twig does the rest):
 *
 * - The controls inside a group with an error carry the invalid mark
 *   themselves, e.g. each radio button of "Type": screen readers seldom say
 *   "invalid" for a group.
 * - A form refused as a whole (its one-time key or the check that it comes
 *   from this website) says so in one text in the summary on top.
 * - After a refused save exactly one element has the focus, so a screen
 *   reader says at once that saving failed and why: the first field with an
 *   error, or else the summary on top.
 */
final class FieldErrorAttributesExtension extends AbstractTypeExtension
{
    /**
     * What the user reads when the website refused the whole form. Both
     * checks mean the same to them, and the form sent back works on the next
     * send. The CSRF check's own sentence is translated into this text in
     * translations/validators+intl-icu.en.json.
     */
    public const string REFUSED = 'Nothing was saved: this form had expired. Everything you entered is still here, so send the form again.';

    public static function getExtendedTypes(): iterable
    {
        return [FormType::class];
    }

    public function finishView(FormView $view, FormInterface $form, array $options): void
    {
        if (self::isGroup($view) && self::hasErrors($view)) {
            foreach ($view->children as $child) {
                // The entries of a list (the teams of a match) are no controls of their own.
                if (!$child->vars['compound']) {
                    $child->vars['attr']['aria-invalid'] = 'true';
                }
            }
        }

        if ($view->parent === null && $form->isSubmitted() && !$form->isValid()) {
            $fieldErrors = self::fieldErrors($view);
            $view->vars['errors'] = self::summaryErrors($form, $view->vars['errors'], $fieldErrors !== []);
            $view->vars['field_errors'] = $fieldErrors;
            if ($fieldErrors !== []) {
                $fieldErrors[0]['target']->vars['attr']['autofocus'] = 'autofocus';
            } elseif (\count($view->vars['errors']) > 0) {
                $view->vars['summary_has_focus'] = true;
            }
        }
    }

    /**
     * The errors of the whole form, each message once. With a field error the
     * refusal is left out: the field says what to fix, and the next send works.
     *
     * @param FormErrorIterator<FormError> $errors
     *
     * @return FormErrorIterator<FormError>
     */
    private static function summaryErrors(FormInterface $form, FormErrorIterator $errors, bool $fieldHasError): FormErrorIterator
    {
        $kept = [];
        foreach ($errors as $error) {
            if ($fieldHasError && self::isRefusal($error)) {
                continue;
            }
            $kept[$error->getMessage()] ??= $error;
        }

        return new FormErrorIterator($form, array_values($kept));
    }

    /**
     * Every field error for the summary on top, in form order: the field (the
     * theme names it by its label) and its own message, and the control a link
     * to it lands on (for a group, its first control). One text for one
     * problem: the summary repeats the message the field shows.
     *
     * A field inside a row of a list carries the row's number, "Team 2", since
     * every row has a field of the same name. Rows count by position, as the
     * match's own message does: a row removed in the browser leaves a gap in
     * the keys.
     *
     * @return list<array{field: FormView, row: ?int, message: string, target: FormView}>
     */
    private static function fieldErrors(FormView $view, ?int $row = null): array
    {
        $entries = [];
        $isList = \in_array('collection', $view->vars['block_prefixes'], true);
        foreach (array_values($view->children) as $index => $child) {
            if (self::hasErrors($child)) {
                $target = $child->vars['compound'] ? (self::firstControl($child) ?? $child) : $child;
                foreach ($child->vars['errors'] as $error) {
                    $entries[] = ['field' => $child, 'row' => $row, 'message' => $error->getMessage(), 'target' => $target];
                }
            }
            if ($child->vars['compound']) {
                array_push($entries, ...self::fieldErrors($child, $isList ? $index + 1 : $row));
            }
        }

        return $entries;
    }

    private static function isRefusal(FormError $error): bool
    {
        return $error->getCause() instanceof CsrfToken
            || $error->getOrigin()?->getConfig()->getType()->getInnerType() instanceof SubmissionKeyType;
    }

    /** A field made of several controls with a label of its own: the theme draws it as a fieldset. */
    private static function isGroup(FormView $view): bool
    {
        return $view->parent !== null && $view->vars['compound'] && $view->vars['label'] !== false;
    }

    private static function hasErrors(FormView $view): bool
    {
        return \count($view->vars['errors']) > 0;
    }

    private static function firstControl(FormView $view): ?FormView
    {
        foreach ($view->children as $child) {
            if (!$child->vars['compound']) {
                if (!\in_array('hidden', $child->vars['block_prefixes'], true)) {
                    return $child;
                }
                continue;
            }
            if (($found = self::firstControl($child)) !== null) {
                return $found;
            }
        }

        return null;
    }
}
