<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\UserEntity;
use App\Repository\UserRepository;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The parts that load after the page ("Your team", the team head's buttons,
 * the pending invitations) say only what the page knows (the user,
 * 2026-11-27; docs/design/daylight.md "Lazy parts"): one quiet line when a
 * load fails, without a reason; "Loading…" only while a request runs; no
 * live region on the first load; after "Try again" the focus goes to the
 * part's heading and a failed retry is said once in a status line outside
 * the frame. The browser side is checked in tests/e2e/lazy_parts.spec.ts.
 */
final class LazyPartStatesTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    public function testYourTeamOnTheHomePage(): void
    {
        $crawler = $this->openAs('captain1', '/');

        $part = $crawler->filter('.home-your-team');
        $this->assertPart(
            $part,
            'home-your-team',
            'Could not load your team.',
            ': your team',
            'Still could not load your team.',
        );
        self::assertSame('#home-your-team-title', $part->attr('data-live-frame-focus-value'));
        self::assertSame('-1', $crawler->filter('#home-your-team-title')->attr('tabindex'));

        // The loading line waits in the frame; CSS shows it only while the frame is busy.
        $loading = $part->filter('turbo-frame .loading-line');
        self::assertCount(1, $loading);
        self::assertSame('Loading…', trim($loading->text()));
        self::assertNull($loading->attr('hidden'));

        $noscript = $part->filter('turbo-frame noscript')->html();
        self::assertStringContainsString('This part needs JavaScript.', $noscript);
        self::assertStringNotContainsString('numbers', $noscript);
    }

    public function testTheTeamHeadShowsNothingWhileItsButtonsLoad(): void
    {
        $crawler = $this->openAs('captain1', $this->teamPath('captain1'));

        $part = $crawler->filter('.team-head__actions');
        $this->assertPart(
            $part,
            'team-actions',
            'Could not load what you can do here.',
            ': what you can do here',
            'Still could not load what you can do here.',
        );
        self::assertSame('h1.team-head__title', $part->attr('data-live-frame-focus-value'));
        self::assertSame('-1', $crawler->filter('h1.team-head__title')->attr('tabindex'));

        // Nothing while they load; "Loading…" comes from its template after "Try again" only.
        self::assertCount(0, $part->filter('turbo-frame .loading-line'));

        $noscript = $part->filter('turbo-frame noscript')->html();
        self::assertStringContainsString('Without JavaScript, this page cannot show what you can do here.', $noscript);
        self::assertStringNotContainsString('join, edit', $noscript);
    }

    public function testThePendingInvitations(): void
    {
        $crawler = $this->openAs('captain1', $this->teamPath('captain1'));

        $part = $crawler->filter('#team-invitations-section');
        $this->assertPart(
            $part,
            'team-invitations',
            'Could not load the invitations.',
            ': the invitations',
            'Still could not load the invitations.',
        );
        self::assertSame('#team-invitations-title', $part->attr('data-live-frame-focus-value'));
        self::assertSame('-1', $crawler->filter('#team-invitations-title')->attr('tabindex'));
        self::assertSame('Loading…', trim($part->filter('turbo-frame .loading-line')->text()));
    }

    /**
     * The actions frame loads for every signed-in viewer, so it says whether
     * the viewer may see the invitations: only then does a failed
     * invitations box show its line.
     */
    public function testTheActionsSayWhoMaySeeTheInvitations(): void
    {
        $path = $this->teamPath('captain1');
        $actions = str_replace('/show', '/actions', $path);

        $crawler = $this->openAs('captain1', $actions);
        self::assertSame('1', $crawler->filter('[data-team-viewer-id]')->attr('data-team-can-view-invitations'));

        $crawler = $this->openAs('referee1', $actions);
        self::assertSame('0', $crawler->filter('[data-team-viewer-id]')->attr('data-team-can-view-invitations'));
    }

    private function assertPart(Crawler $part, string $frameId, string $failed, string $hiddenAddition, string $retryFailed): void
    {
        self::assertCount(1, $part);
        self::assertStringContainsString('live-frame', (string) $part->attr('data-controller'));

        // No live region: nothing is said on the first load.
        $frame = $part->filter('turbo-frame#' . $frameId);
        self::assertCount(1, $frame);
        self::assertNull($frame->attr('aria-live'));

        // One template for every failure; no offline state with a guessed reason.
        self::assertCount(1, $part->filter('template[data-live-frame-target="error"]'));
        self::assertCount(0, $part->filter('template[data-live-frame-target="offline"]'));
        $error = $part->filter('template[data-live-frame-target="error"]')->html();
        $line = new Crawler($error);
        self::assertCount(1, $line->filter('p.failed-line'));
        self::assertNull($line->filter('p.failed-line')->attr('role'));
        self::assertCount(0, $line->filter('[role]'));
        self::assertStringContainsString($failed, $line->filter('p.failed-line')->text());
        $button = $line->filter('p.failed-line button[data-action="live-frame#retry"]');
        // The name starts with the visible text (WCAG 2.5.3).
        self::assertSame('Try again', trim($button->text()));
        self::assertSame('Try again' . $hiddenAddition, $button->attr('aria-label'));
        self::assertStringNotContainsStringIgnoringCase('connection', $error);
        self::assertStringNotContainsString('still works', $error);
        self::assertStringNotContainsString('complete', $error);

        // A failed retry is said once, in a status line outside the frame
        // (aria-busy on the frame would hold it back).
        $status = $part->filter('[role="status"][data-live-frame-target="status"]');
        self::assertCount(1, $status);
        self::assertCount(0, $frame->filter('[role="status"]'));
        self::assertStringContainsString('visually-hidden', (string) $status->attr('class'));
        self::assertSame('', trim($status->text()));
        self::assertSame($retryFailed, $part->attr('data-live-frame-retry-failed-value'));

        // "Try again" brings back "Loading…".
        $loading = new Crawler($part->filter('template[data-live-frame-target="loading"]')->html());
        self::assertSame('Loading…', trim($loading->filter('.loading-line')->text()));
    }

    private function openAs(string $persona, string $path): Crawler
    {
        $this->client->request('GET', '/login/test/' . $persona);
        self::assertResponseRedirects('/');
        $crawler = $this->client->request('GET', $path);
        self::assertResponseIsSuccessful();

        return $crawler;
    }

    private function teamPath(string $persona): string
    {
        $user = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => $persona]);
        self::assertInstanceOf(UserEntity::class, $user);
        self::assertNotNull($user->team, sprintf('Fixture: %s owns a team.', $persona));

        return sprintf('/teams/%d/show', $user->team->id);
    }
}
