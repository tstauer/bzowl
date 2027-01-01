<?php

declare(strict_types=1);

namespace App\Tests\Twig;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Every submit button says what is happening while its form is on its way
 * (Daylight, "A button while its form is on its way"): it carries its busy
 * word, and the two lines under it are in the page from the start, so screen
 * readers hear what assets/submitting.js writes into them later.
 */
final class SubmitButtonTemplateTest extends KernelTestCase
{
    private const string TEMPLATE = 'components/submit_button.html.twig';

    /**
     * @param array<string, mixed> $context
     */
    private function render(array $context): Crawler
    {
        $twig = static::getContainer()->get('twig');

        return new Crawler('<div id="root">' . $twig->render(self::TEMPLATE, $context) . '</div>');
    }

    public function testTheLabelAndTheBusyWordShareTheButton(): void
    {
        $crawler = $this->render(['label' => 'Delete message', 'busy' => 'Deleting…', 'variant' => 'danger']);

        $button = $crawler->filter('button');
        self::assertCount(1, $button);
        self::assertSame('submit', $button->attr('type'));
        self::assertSame('btn btn--danger', $button->attr('class'));
        self::assertSame('Delete message', $button->filter('.btn__text > .btn__label')->text());
        self::assertSame('Deleting…', $button->filter('.btn__text > .btn__busy')->text());
        // The busy word is not read out: the button keeps its name.
        self::assertSame('true', $button->filter('.btn__busy')->attr('aria-hidden'));
        self::assertCount(1, $button->filter('.btn__busy > .spinner:first-child'));
        self::assertNull($button->attr('disabled'));
        self::assertNull($button->attr('aria-disabled'));
    }

    public function testPrimaryIsTheDefaultAndFurtherClassesAndANameCanBeGiven(): void
    {
        $crawler = $this->render([
            'label' => 'Revoke',
            'busy' => 'Revoking…',
            'variant' => 'secondary',
            'class' => 'btn--small',
            'aria_label' => 'Revoke the invitation to blinkfast',
        ]);
        self::assertSame('btn btn--secondary btn--small', $crawler->filter('button')->attr('class'));
        self::assertSame('Revoke the invitation to blinkfast', $crawler->filter('button')->attr('aria-label'));

        $plain = $this->render(['label' => 'Send', 'busy' => 'Sending…']);
        self::assertSame('btn btn--primary', $plain->filter('button')->attr('class'));
        self::assertNull($plain->filter('button')->attr('aria-label'));
    }

    public function testTheLinesFollowTheButtonEmptyWithTheirTexts(): void
    {
        $crawler = $this->render(['label' => 'Delete message', 'busy' => 'Deleting…']);

        $lines = $crawler->filter('button + .send-lines');
        self::assertCount(1, $lines);
        self::assertSame('', $lines->filter('p[role="status"]')->text());
        self::assertSame('', $lines->filter('p[role="alert"]')->text());
        self::assertSame('Still waiting for the website’s answer…', $lines->attr('data-waiting'));
        self::assertSame(
            'No answer from the website. It may still have worked, so check before you try again.',
            $lines->attr('data-no-answer'),
        );
        // A failed request says the same: the page cannot tell no connection
        // from a website out of reach (the user, 2026-11-27).
        self::assertNull($lines->attr('data-offline'));
        // A form without fields does not speak of what was entered.
        self::assertNull($lines->attr('data-kept'));
        self::assertStringContainsString('send-line__icon', $lines->filter('template')->html());
    }

    public function testAFormWithFieldsSaysTheyAreKept(): void
    {
        $crawler = $this->render(['label' => 'Send', 'busy' => 'Sending…', 'fields' => true]);

        self::assertSame('Everything you entered is still here.', $crawler->filter('.send-lines')->attr('data-kept'));
    }

    public function testASearchOnlyAsksToTryAgain(): void
    {
        $crawler = $this->render(['label' => 'Search', 'busy' => 'Searching…', 'search' => true]);

        self::assertSame('No answer from the website. Try again.', $crawler->filter('.send-lines')->attr('data-no-answer'));
        self::assertNull($crawler->filter('.send-lines')->attr('data-kept'));
    }

    /**
     * A search stores nothing, so it does not warn against sending it again;
     * every other form does.
     */
    public function testEverySearchAndNoOtherFormIsMarkedAsOne(): void
    {
        $searches = [];
        $marked = [];
        $root = dirname(__DIR__, 2) . '/templates';
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root)) as $file) {
            if (!$file->isFile() || !str_ends_with($file->getFilename(), '.twig')) {
                continue;
            }
            $source = (string) file_get_contents($file->getPathname());
            $name = substr($file->getPathname(), strlen($root) + 1);
            if (preg_match('/<form[^>]*\brole="search"/', $source) === 1) {
                $searches[] = $name;
            }
            if (preg_match('/\bsearch: true\b/', $source) === 1) {
                $marked[] = $name;
            }
        }
        sort($searches);
        sort($marked);

        self::assertSame(['pages/match/_search.html.twig', 'pages/user/_search.html.twig'], $searches);
        self::assertSame($searches, $marked);
    }

    public function testEverySubmitButtonInTheTemplatesIsThisOne(): void
    {
        $offenders = [];
        $root = dirname(__DIR__, 2) . '/templates';
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root)) as $file) {
            if (!$file->isFile() || !str_ends_with($file->getFilename(), '.twig')
                || str_ends_with($file->getPathname(), self::TEMPLATE)) {
                continue;
            }
            // A button only there without JavaScript has no script to say its busy word.
            $source = (string) preg_replace('~<noscript>.*?</noscript>~s', '', (string) file_get_contents($file->getPathname()));
            // A submit button by attribute, a button without a type (it submits),
            // or a whole form rendered with a button from its type.
            if (preg_match('/type=["\']submit|<button(?![^>]*\btype=)|SubmitType|form\(form\)/', $source) === 1) {
                $offenders[] = substr($file->getPathname(), strlen($root) + 1);
            }
        }

        self::assertSame([], $offenders, 'Write submit buttons with ' . self::TEMPLATE . '.');
    }

    public function testNoFormTypeAddsASubmitButton(): void
    {
        $offenders = [];
        $root = dirname(__DIR__, 2) . '/src/Form';
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root)) as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), '.php')
                && str_contains((string) file_get_contents($file->getPathname()), 'SubmitType')) {
                $offenders[] = $file->getFilename();
            }
        }

        self::assertSame([], $offenders, 'Write the button in the template with ' . self::TEMPLATE . '.');
    }
}
