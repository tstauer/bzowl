<?php

declare(strict_types=1);

namespace App\Tests\Application;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * Every page marks the section it belongs to in the navigation, also the
 * pages that ask first (design/daylight: player-invite, team-invitation-accept).
 */
final class MenuSectionTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function routes(): iterable
    {
        yield 'a player' => ['app_user_show', 'Players'];
        yield 'inviting a player' => ['app_user_invite_ask', 'Players'];
        yield 'banning a player' => ['app_user_ban', 'Players'];
        yield 'lifting a ban' => ['app_user_ban_lift', 'Players'];
        yield 'the team invitations' => ['app_team_invitation_list', 'Teams'];
        yield 'accepting an invitation' => ['app_team_invitation_accept', 'Teams'];
        yield 'removing a member' => ['app_team_member_remove', 'Teams'];
        yield 'inactive teams' => ['app_team_list_inactive', 'Teams'];
        yield 'a match' => ['app_match_show', 'Matches'];
        yield 'a season' => ['app_season_show', 'Seasons'];
        yield 'one news entry' => ['app_news_show', 'News'];
        yield 'home' => ['app_home', null];
        yield 'a message' => ['app_message_show', null];
    }

    public function testTheEntrysOwnPageIsTheCurrentPage(): void
    {
        self::assertSame(['page'], $this->page('app_team_list')->filter('.nav--item[aria-current]')->extract(['aria-current']));
    }

    #[DataProvider('routes')]
    public function testThePageMarksItsSection(string $route, ?string $section): void
    {
        $page = $this->page($route);
        $active = $page->filter('.nav--item.is-active .nav__label');

        self::assertSame(null === $section ? [] : [$section], $active->each(static fn (Crawler $label): string => trim($label->text())));
        // Said as well as coloured; "page" is for the page the entry leads to.
        self::assertSame(null === $section ? [] : ['true'], $page->filter('.nav--item[aria-current]')->extract(['aria-current']));
    }

    private function page(string $route): Crawler
    {
        self::bootKernel();
        $request = Request::create('/');
        $request->attributes->set('_route', $route);
        $request->setSession(new Session(new MockArraySessionStorage()));
        self::getContainer()->get(RequestStack::class)->push($request);

        return new Crawler(self::getContainer()->get('twig')->render('base.html.twig'));
    }
}
