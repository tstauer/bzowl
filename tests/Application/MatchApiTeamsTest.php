<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Enum\UserStatusEnum;

/**
 * The game server shows the league team next to each player. It asks for all
 * teams at once, because it has to know the name at the moment somebody joins.
 */
final class MatchApiTeamsTest extends MatchApiTestCase
{
    private const string PATH = '/api/v1/teams';

    public function testAGameServerGetsTheTeamsWithTheirPlayers(): void
    {
        $team = $this->persistTeam($bzids = [$this->uniqueBzid(), $this->uniqueBzid()]);
        $this->persistPlayer($loner = $this->uniqueBzid());

        $teams = $this->teams();

        self::assertSame($team->name, $teams[$team->id]['team_name']);
        self::assertEqualsCanonicalizing($bzids, array_column($teams[$team->id]['players'], 'bzid'));
        self::assertStringNotContainsString($loner, (string) $this->client->getResponse()->getContent());
    }

    public function testOnlyActiveTeamsAndPlayersAreListed(): void
    {
        $gone = $this->persistTeam([$this->uniqueBzid()]);
        $gone->isDeactivated = true;
        $left = $this->uniqueBzid();
        $team = $this->persistTeam([$stays = $this->uniqueBzid(), $left]);
        $team->members->last()->status = UserStatusEnum::DELETED;
        $this->entityManager->flush();

        $teams = $this->teams();

        self::assertArrayNotHasKey($gone->id, $teams);
        self::assertSame([['bzid' => $stays]], $teams[$team->id]['players']);
    }

    public function testNobodyGetsTheListWithoutAToken(): void
    {
        $this->client->request('GET', self::PATH);

        self::assertResponseStatusCodeSame(401);
        self::assertSame('unauthorized', $this->json()['code']);
    }

    /**
     * @return array<int, array{team_id: int, team_name: string, players: list<array{bzid: string}>}> by team id
     */
    private function teams(): array
    {
        [, $token] = $this->persistServerWithToken();
        $this->client->request('GET', self::PATH, server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $token]);
        self::assertResponseIsSuccessful();

        return array_column($this->json()['teams'], null, 'team_id');
    }
}
