<?php

declare(strict_types=1);

namespace App\Tests\Application;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Without a mail server (MAILER_DSN null://null, as in the tests) nothing offers e-mail. */
final class EmailNotificationsWithoutMailServerTest extends WebTestCase
{
    public function testThereIsNoPage(): void
    {
        $client = static::createClient();
        $client->request('GET', '/login/test/player1');

        $client->request('GET', '/email-notifications');

        self::assertResponseStatusCodeSame(404);
    }

    public function testTheAccountMenuDoesNotOfferIt(): void
    {
        $client = static::createClient();
        $client->request('GET', '/login/test/player1');

        $client->request('GET', '/news');

        self::assertSelectorExists('#account-menu');
        self::assertSelectorTextNotContains('#account-menu', 'E-mail');
    }
}
