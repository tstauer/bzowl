<?php

declare(strict_types=1);

namespace App\Tests\Application;

use Monolog\Handler\TestHandler;
use Monolog\Level;
use Monolog\LogRecord;

/**
 * What game servers send, and what became of it, is in a log of its own. An
 * admin looks there when a server says that its match is missing.
 */
final class MatchApiLogTest extends MatchApiTestCase
{
    private const string LINEUP = '/api/v1/matches/lineup';
    private const string REPORT = '/api/v1/matches';

    private TestHandler $log;

    protected function setUp(): void
    {
        parent::setUp();
        $this->log = $this->recordLog();
    }

    public function testAStoredMatchIsInTheLog(): void
    {
        [$server, $token] = $this->persistServerWithToken();

        $this->postJson(self::REPORT, $this->report(), $token);

        self::assertResponseStatusCodeSame(201);
        self::assertSame($server->name, $this->onlyRecord('Match {match} reported by game server {server}')->context['server']);
    }

    public function testARefusedMatchIsInTheLogWithTheServerAndTheReasons(): void
    {
        [$server, $token] = $this->persistServerWithToken();

        $this->postJson(self::REPORT, $this->report(['duration_seconds' => 60]), $token);

        self::assertResponseStatusCodeSame(422);
        $record = $this->onlyRecord('Game server {server} refused at {path}: {reason}');
        self::assertSame(Level::Notice, $record->level);
        self::assertSame($server->name, $record->context['server']);
        self::assertSame(self::REPORT, $record->context['path']);
        self::assertSame('The request is not valid.', $record->context['reason']);
        self::assertSame('duration_seconds', $record->context['errors'][0]['field']);
    }

    public function testAMatchThatIsTooOldIsAWarning(): void
    {
        [, $token] = $this->persistServerWithToken();

        $this->postJson(self::REPORT, $this->report(['started_at' => '2026-08-24T18:00:03Z']), $token);

        self::assertResponseStatusCodeSame(422);
        self::assertTrue($this->log->hasWarningThatContains('the match ended more than'));
    }

    public function testAWrongTokenIsInTheLogButNeverTheTokenItself(): void
    {
        $token = str_repeat('0', 64);

        $this->postJson(self::LINEUP, '{}', $token);

        self::assertResponseStatusCodeSame(401);
        self::assertSame('127.0.0.1', $this->onlyRecord('Match API request refused: {reason}')->context['ip']);
        self::assertStringNotContainsString($token, serialize(array_map(static fn(LogRecord $record): array => $record->toArray(), $this->log->getRecords())));
    }

    private function onlyRecord(string $message): LogRecord
    {
        $records = array_values(array_filter(
            $this->log->getRecords(),
            static fn(LogRecord $record): bool => $record->message === $message,
        ));
        self::assertCount(1, $records);

        return $records[0];
    }

    /**
     * @param array<string, mixed> $change
     *
     * @return array<string, mixed>
     */
    private function report(array $change = []): array
    {
        $red = $this->persistTeam([$redBzid = $this->uniqueBzid()]);
        $green = $this->persistTeam([$greenBzid = $this->uniqueBzid()]);

        return $change + [
            'id' => '0b6f3b1e-6a0c-4b43-9a53-0d7b1c1f2a11',
            'type' => 'official',
            'started_at' => '2026-09-01T19:20:00Z',
            'duration_seconds' => 1800,
            'teams' => [
                ['color' => 'red', 'team_id' => $red->id, 'score' => 3, 'players' => [['bzid' => $redBzid, 'callsign' => 'Red']]],
                ['color' => 'green', 'team_id' => $green->id, 'score' => 1, 'players' => [['bzid' => $greenBzid, 'callsign' => 'Green']]],
            ],
        ];
    }
}
