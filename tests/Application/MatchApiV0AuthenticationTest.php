<?php

declare(strict_types=1);

namespace App\Tests\Application;

/**
 * The plugin from before the match API has no place for a token of its own. It
 * comes as the password in the address of the website, and only there.
 */
final class MatchApiV0AuthenticationTest extends MatchApiV0TestCase
{
    public function testTheTokenInTheAddressLetsAServerIn(): void
    {
        $this->postForm(['query' => 'teamNameQuery', 'teamPlayers' => '1'], $this->token);

        self::assertResponseIsSuccessful();
    }

    public function testNobodyGetsInWithoutAToken(): void
    {
        $this->postForm(['query' => 'teamNameQuery', 'teamPlayers' => '1'], null);

        self::assertResponseStatusCodeSame(401);
    }

    public function testAnUnknownTokenIsRefused(): void
    {
        $this->postForm(['query' => 'teamNameQuery', 'teamPlayers' => '1'], str_repeat('0', 64));

        self::assertResponseStatusCodeSame(401);
    }

    public function testATokenAsAPasswordOpensNothingButThisAddress(): void
    {
        $this->postForm([], $this->token, '/api/v1/matches/lineup');

        self::assertResponseStatusCodeSame(401);
    }
}
