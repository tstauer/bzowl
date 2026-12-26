<?php

declare(strict_types=1);

namespace App\Tests\Application;

use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/** Bookmarks and forum links to the old website's lists lead to the lists here. */
final class OldAddressTest extends WebTestCase
{
    #[TestWith(['/Teams/', '/teams'])]
    #[TestWith(['/Matches/', '/matches'])]
    #[TestWith(['/News/', '/news'])]
    #[TestWith(['/PM/', '/messages'])]
    #[TestWith(['/Online/', '/users'])]
    #[TestWith(['/Pages/', '/pages'])]
    #[TestWith(['/Players/', '/users'])]
    #[TestWith(['/players', '/users'])]
    #[TestWith(['/Teams/?profile=abc', '/teams'])]
    #[TestWith(['/Teams/?profile[]=12', '/teams'])]
    #[TestWith(['/Teams/?join=12', '/teams'])]
    public function testAnOldAddressLeadsToTheNewPage(string $old, string $new): void
    {
        $client = static::createClient();

        $client->request('GET', $old);

        self::assertResponseRedirects($new, Response::HTTP_MOVED_PERMANENTLY);
    }

    /** An import keeps the numbers (docs/operations/import.md). */
    #[TestWith(['/Players/?profile=12', '/users/12/show'])]
    #[TestWith(['/players/12', '/users/12/show'])]
    #[TestWith(['/players/12/anna-b', '/users/12/show'])]
    #[TestWith(['/players/12/matches', '/users/12/show'])]
    public function testAnOldPlayerLinkLeadsToThePlayer(string $old, string $new): void
    {
        $this->testAnOldAddressLeadsToTheNewPage($old, $new);
    }

    #[TestWith(['/Teams/?profile=12', '/teams/12/show'])]
    #[TestWith(['/teams/12', '/teams/12/show'])]
    #[TestWith(['/teams/12/members', '/teams/12/show'])]
    #[TestWith(['/matches/12', '/matches/12/show'])]
    public function testAnOldLinkToATeamOrAMatchLeadsThere(string $old, string $new): void
    {
        $this->testAnOldAddressLeadsToTheNewPage($old, $new);
    }

    /** Only links with a number: the names in the addresses are not kept. */
    #[TestWith(['/players/anna-b'])]
    #[TestWith(['/teams/tigers'])]
    #[TestWith(['/Config/'])]
    #[TestWith(['/Logout/'])]
    public function testAnOldAddressWithoutANewPageIsNotFound(string $old): void
    {
        $client = static::createClient();

        $client->request('GET', $old);

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }
}
