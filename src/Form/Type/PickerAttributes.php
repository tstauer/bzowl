<?php

declare(strict_types=1);

namespace App\Form\Type;

use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The HTML attributes a picker's <select> carries for assets/picker.js: which
 * kind of picker it is, and its texts, translated on the server. "%name%" and
 * "%query%" are filled in by the browser, e.g. "Remove %name%" becomes
 * "Remove vhackett".
 */
final class PickerAttributes
{
    /**
     * @param 'player'|'recipient' $kind
     *
     * @return array<string, string>
     */
    public static function for(TranslatorInterface $translator, string $kind): array
    {
        return [
            'data-picker' => $kind,
            'data-picker-remove' => $translator->trans('picker.action.remove', ['name' => '%name%']),
            'data-picker-added' => $translator->trans('picker.status.added', ['name' => '%name%']),
            'data-picker-removed' => $translator->trans('picker.status.removed', ['name' => '%name%']),
            'data-picker-searching' => $translator->trans('picker.status.searching'),
            'data-picker-failed' => $translator->trans('picker.status.failed'),
            'data-picker-no-results' => $translator->trans('picker.' . $kind . '.no_results', ['query' => '%query%']),
            'data-picker-kind-label' => $translator->trans('picker.team.kind'),
        ];
    }
}
