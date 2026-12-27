<?php

declare(strict_types=1);

namespace App\Tests\Application;

/**
 * The example answers in tests/fixtures/match-api are what the game server
 * plugin is tested with. The website has to answer in the same form, or the
 * plugin would read examples nobody sends.
 */
final class MatchApiExampleAnswersTest extends MatchApiTestCase
{
    private const string FIXTURES = __DIR__ . '/../fixtures/match-api/';

    public function testTheAnswerToALineupLooksLikeTheExample(): void
    {
        [, $token] = $this->persistServerWithToken();
        $guest = $this->persistPlayer($this->uniqueBzid());
        $this->persistTeam([$member = $this->uniqueBzid()]);

        $this->postJson('/api/v1/matches/lineup', ['type' => 'official', 'teams' => [
            ['color' => 'red', 'players' => [['bzid' => (string) $guest->bzbbId]]],
            ['color' => 'green', 'players' => [['bzid' => $member]]],
        ]], $token);

        $this->assertLooksLike('lineup-answer.json');
    }

    public function testARefusedLineupLooksLikeTheExample(): void
    {
        [, $token] = $this->persistServerWithToken();
        $this->persistTeam([$member = $this->uniqueBzid()]);

        $this->postJson('/api/v1/matches/lineup', ['type' => 'fun', 'teams' => [
            ['color' => 'red', 'players' => [['bzid' => $member]]],
            ['color' => 'green', 'players' => [['bzid' => $this->uniqueBzid(), 'callsign' => 'Mallory']]],
        ]], $token);

        $this->assertLooksLike('lineup-rejected-answer.json');
    }

    public function testTheAnswerToAReportLooksLikeTheExample(): void
    {
        [, $token] = $this->persistServerWithToken();
        $red = $this->persistTeam([$redPlayer = $this->uniqueBzid()]);
        $green = $this->persistTeam([$greenPlayer = $this->uniqueBzid()]);

        $this->postJson('/api/v1/matches', [
            'id' => 'c0a8f1de-5c1b-4e55-9a53-0d9f3f1b7a10',
            'type' => 'official',
            'started_at' => '2026-09-01T19:00:00Z',
            'duration_seconds' => 1800,
            'teams' => [
                ['color' => 'red', 'team_id' => $red->id, 'score' => 3, 'players' => [['bzid' => $redPlayer]]],
                ['color' => 'green', 'team_id' => $green->id, 'score' => 1, 'players' => [
                    ['bzid' => $greenPlayer],
                    ['bzid' => $this->uniqueBzid(), 'callsign' => 'Mallory'],
                ]],
            ],
        ], $token);

        $this->assertLooksLike('report-answer.json');
    }

    public function testTheListOfTeamsLooksLikeTheExample(): void
    {
        [, $token] = $this->persistServerWithToken();
        $this->persistTeam([$this->uniqueBzid(), $this->uniqueBzid()]);

        $this->client->request('GET', '/api/v1/teams', server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $token]);

        $expected = json_decode((string) file_get_contents(self::FIXTURES . 'teams-answer.json'), true, flags: JSON_THROW_ON_ERROR);
        $answer = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        // How many teams there are depends on the fixtures: the last one is the one from above.
        $answer['teams'] = [end($answer['teams'])];
        self::assertEquals($this->form($expected), $this->form($answer));
    }

    public function testARefusedTokenLooksLikeTheExample(): void
    {
        $this->postJson('/api/v1/matches', [], str_repeat('0', 64));

        $this->assertLooksLike('unauthorized-answer.json');
    }

    private function assertLooksLike(string $example): void
    {
        $expected = json_decode((string) file_get_contents(self::FIXTURES . $example), true, flags: JSON_THROW_ON_ERROR);
        $answer = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);

        self::assertEquals($this->form($expected), $this->form($answer));
    }

    /**
     * The fields and the types of their values, without the values.
     */
    private function form(mixed $value): mixed
    {
        return is_array($value) ? array_map($this->form(...), $value) : get_debug_type($value);
    }
}
