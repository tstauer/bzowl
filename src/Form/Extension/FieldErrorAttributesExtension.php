<?php

declare(strict_types=1);

namespace App\Form\Extension;

use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;

/**
 * Daylight's "Errors at the field", the parts the form theme cannot reach
 * (templates/form/form_theme.html.twig does the rest):
 *
 * - The controls inside a group with an error carry the invalid mark
 *   themselves, e.g. each radio button of "Type": screen readers seldom say
 *   "invalid" for a group.
 * - After a refused save the first field with an error gets the focus, so a
 *   screen reader says at once that saving failed and why.
 */
final class FieldErrorAttributesExtension extends AbstractTypeExtension
{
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
            $first = self::firstInvalidControl($view);
            if ($first !== null) {
                $first->vars['attr']['autofocus'] = 'autofocus';
            }
        }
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

    /** The control to focus for the first field with an error, in form order. */
    private static function firstInvalidControl(FormView $view): ?FormView
    {
        foreach ($view->children as $child) {
            if (self::hasErrors($child)) {
                return $child->vars['compound'] ? self::firstControl($child) : $child;
            }
            if ($child->vars['compound'] && ($found = self::firstInvalidControl($child)) !== null) {
                return $found;
            }
        }

        return null;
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
