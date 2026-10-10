<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Repository\UserRepository;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class UserShowPageTest extends WebTestCase
{
    public function testTheProfileShowsRecentActivityAndMatchesPlayed(): void
    {
        $client = static::createClient();
        $player = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => 'player1']);

        $client->request('GET', '/users/' . $player->id . '/show');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.dl-grid', 'Activity (last 45 days)');
        self::assertSelectorTextContains('.dl-grid', 'Matches played');
    }
}
