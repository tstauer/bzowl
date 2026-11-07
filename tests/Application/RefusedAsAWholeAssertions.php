<?php

declare(strict_types=1);

namespace App\Tests\Application;

use Symfony\Component\DomCrawler\Crawler;

/**
 * Daylight "Refused as a whole": a form refused for no field's sake shows the
 * summary as its first element, with the one text, and the summary alone has
 * the focus, so a screen reader reads it at once.
 */
trait RefusedAsAWholeAssertions
{
    private const string REFUSED = 'Nothing was saved: this form had expired. Everything you entered is still here, so send the form again.';

    private static function assertRefusedAsAWhole(Crawler $crawler, string $formName): void
    {
        $form = $crawler->filter(sprintf('form[name="%s"]', $formName));
        self::assertCount(1, $form, sprintf('The page shows the form "%s".', $formName));
        $summary = $form->filter('.alert--error');
        self::assertCount(1, $summary);
        self::assertSame([], self::controlsBefore($form, $summary->getNode(0)), 'The summary comes first in the form.');
        self::assertSame('1 problem needs your attention', trim($summary->filter('.alert__title')->text()));
        self::assertSame([self::REFUSED], $summary->filter('.alert__body > p:not(.alert__title)')->each(
            static fn(Crawler $line): string => trim($line->text()),
        ));
        // The alert sits inside the focused box, to keep it from being read twice.
        self::assertNull($summary->attr('role'));
        self::assertSame('alert', $summary->filter('.alert__body')->attr('role'));
        self::assertSame('-1', $summary->attr('tabindex'));
        self::assertSame(1, $crawler->filter('[autofocus]')->count());
        self::assertNotNull($summary->attr('autofocus'));
    }

    /**
     * The visible controls of the form that come before the node, in page
     * order. A form drawn whole wraps its content in one element, so the
     * summary need not be the form's own first child.
     *
     * @return list<string>
     */
    private static function controlsBefore(Crawler $form, ?\DOMNode $node): array
    {
        $before = [];
        foreach ($form->filter('input:not([type="hidden"]), select, textarea, button') as $control) {
            if ($node !== null && ($node->compareDocumentPosition($control) & \DOMNode::DOCUMENT_POSITION_PRECEDING) !== 0) {
                $before[] = $control->nodeName;
            }
        }

        return $before;
    }
}
