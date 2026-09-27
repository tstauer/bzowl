<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Repository\UserPresenceRepository;
use App\Repository\UserRepository;
use App\Service\UserService;
use DateTimeImmutable;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The player list is paginated: at most one page of players per request,
 * a page navigation when there is more than one page, and 404 for pages
 * that do not exist (instead of an empty table).
 */
final class UserListPageTest extends WebTestCase
{
    public function testFirstPageShowsAtMostOnePageOfPlayers(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/users');

        self::assertResponseIsSuccessful();
        $total = static::getContainer()->get(UserRepository::class)->countActive();
        self::assertCount(min($total, UserService::LIST_PAGE_SIZE), $crawler->filter('table tbody tr td[data-label="Name"]'));
        self::assertCount($total > UserService::LIST_PAGE_SIZE ? 1 : 0, $crawler->filter('nav.pagination'));
    }

    public function testLastPageIsReachable(): void
    {
        $client = static::createClient();
        $total = static::getContainer()->get(UserRepository::class)->countActive();
        $lastPage = max(1, (int) ceil($total / UserService::LIST_PAGE_SIZE));

        $crawler = $client->request('GET', '/users?page=' . $lastPage);

        self::assertResponseIsSuccessful();
        $expectedRows = $total === 0 ? 0 : $total - ($lastPage - 1) * UserService::LIST_PAGE_SIZE;
        self::assertCount($expectedRows, $crawler->filter('table tbody tr td[data-label="Name"]'));
    }

    public function testOnlineNowListsRecentPlayersOnTheFirstPageOnly(): void
    {
        $client = static::createClient();
        $container = static::getContainer();
        $users = $container->get(UserRepository::class);
        $presence = $container->get(UserPresenceRepository::class);
        // referee: heartbeat just now; teamleader: an hour ago, outside the window.
        $presence->touch($users->findOneBy(['username' => 'referee']), new DateTimeImmutable());
        $presence->touch($users->findOneBy(['username' => 'teamleader']), new DateTimeImmutable('-1 hour'));

        $crawler = $client->request('GET', '/users');

        self::assertResponseIsSuccessful();
        $block = $crawler->filter('section.online-players');
        self::assertCount(1, $block);
        $names = $block->filter('.online-player__name')->each(static fn($node): string => $node->text());
        self::assertContains('referee', $names);
        self::assertNotContains('teamleader', $names);

        if ($users->countActive() > UserService::LIST_PAGE_SIZE) {
            $crawler = $client->request('GET', '/users?page=2');
            self::assertCount(0, $crawler->filter('section.online-players'));
        }
    }

    /** @return iterable<string, array{string}> */
    public static function provideMissingPages(): iterable
    {
        yield 'page zero' => ['0'];
        yield 'negative page' => ['-1'];
        yield 'far beyond the last page' => ['9999'];
        yield 'not a number' => ['abc'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('provideMissingPages')]
    public function testMissingPagesAnswerNotFound(string $page): void
    {
        $client = static::createClient();
        $client->request('GET', '/users?page=' . $page);

        self::assertResponseStatusCodeSame(404);
    }
}
