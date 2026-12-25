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
    // The old website's ids mean nothing here, so a link to one team leads to the list.
    #[TestWith(['/Teams/?profile=12', '/teams'])]
    public function testAnOldAddressLeadsToTheNewPage(string $old, string $new): void
    {
        $client = static::createClient();

        $client->request('GET', $old);

        self::assertResponseRedirects($new, Response::HTTP_MOVED_PERMANENTLY);
    }

    #[TestWith(['/Config/'])]
    #[TestWith(['/Logout/'])]
    public function testAnOldAddressWithoutANewPageIsNotFound(string $old): void
    {
        $client = static::createClient();

        $client->request('GET', $old);

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }
}
