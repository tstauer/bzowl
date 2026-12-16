<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Repository\TeamRepository;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * A match that moved no rating says "not rated" in the team's and the
 * player's recent matches, in lower case as the reference writes it
 * (design/daylight README "Player page: the rating after each match").
 * The tag in the match list stays "Not rated".
 */
final class TeamMatchesNotRatedTest extends WebTestCase
{
    public function testAFunMatchIsNotRatedInLowerCase(): void
    {
        $client = static::createClient();
        $team = static::getContainer()->get(TeamRepository::class)->findOneBy(['name' => 'Fun Team A']);
        self::assertNotNull($team);

        $crawler = $client->request('GET', '/teams/' . $team->id . '/show');

        $cells = $crawler->filter('.team-matches .ledger__none')->each(static fn(Crawler $cell): string => trim($cell->text()));
        self::assertNotSame([], $cells);
        self::assertSame(['not rated'], array_values(array_unique($cells)));
    }

    /** The column is "Rating", as the reference heads it on the team page. */
    public function testTheColumnOfTheChangeIsHeadedRating(): void
    {
        $client = static::createClient();
        $team = static::getContainer()->get(TeamRepository::class)->findOneBy(['name' => 'Fun Team A']);

        $crawler = $client->request('GET', '/teams/' . $team->id . '/show');

        self::assertSame('Rating', trim($crawler->filter('.team-matches th.team-matches__change')->text()));
    }
}
