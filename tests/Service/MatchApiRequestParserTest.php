<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Enum\MatchTypeEnum;
use App\Exception\MatchApiException;
use App\Service\MatchApiRequestParser;
use App\Service\MatchApiRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Validator\Validation;

/**
 * What a game server may send. The parser is the only place that reads the raw
 * JSON, so everything behind it works with checked, typed data.
 * The rules are the ones of docs/infrastructure/match-api.md.
 */
final class MatchApiRequestParserTest extends TestCase
{
    private const string NOW = '2026-10-10 19:00:00 UTC';
    private const string REPORT_ID = '6f1c0c1e-2a4b-4c8d-9e0f-1a2b3c4d5e6f';
    private const int MIN_DURATION = 900;

    public function testLineupIsReadIntoTypedData(): void
    {
        $lineup = $this->parser()->parseLineup(self::json(self::lineup()));

        self::assertSame(MatchTypeEnum::OFFICIAL, $lineup->type);
        self::assertCount(2, $lineup->teams);
        self::assertSame('red', $lineup->teams[0]->color);
        self::assertSame('4711', $lineup->teams[0]->players[0]->bzid);
        self::assertSame('Alice', $lineup->teams[0]->players[0]->callsign);
        self::assertSame('green', $lineup->teams[1]->color);
    }

    public function testCallsignIsOptional(): void
    {
        $payload = self::lineup();
        unset($payload['teams'][0]['players'][0]['callsign']);

        $lineup = $this->parser()->parseLineup(self::json($payload));

        self::assertSame('', $lineup->teams[0]->players[0]->callsign);
    }

    public function testLineupMayHaveMoreThanTwoTeams(): void
    {
        $payload = self::lineup();
        $payload['teams'][] = ['color' => 'blue', 'players' => [['bzid' => '4713', 'callsign' => 'Carol']]];
        $payload['teams'][] = ['color' => 'purple', 'players' => [['bzid' => '4714', 'callsign' => 'Dave']]];

        self::assertCount(4, $this->parser()->parseLineup(self::json($payload))->teams);
    }

    public function testUnknownFieldsAreIgnored(): void
    {
        // A newer game server plugin may send more than this website knows.
        $payload = self::lineup();
        $payload['server_name'] = 'Match server 1';
        $payload['teams'][0]['players'][0]['played_seconds'] = 1800;

        self::assertCount(2, $this->parser()->parseLineup(self::json($payload))->teams);
    }

    public function testVersionInTheBodyIsNotPartOfTheContract(): void
    {
        // The version stands in the path only. A body that names one is read like any other.
        $payload = ['version' => 7] + self::report();

        self::assertSame(self::REPORT_ID, $this->parser()->parseReport(self::json($payload))->reportId);
    }

    public function testReportIsReadIntoTypedData(): void
    {
        $report = $this->parser()->parseReport(self::json(self::report()));

        self::assertSame(self::REPORT_ID, $report->reportId);
        self::assertSame(MatchTypeEnum::OFFICIAL, $report->type);
        self::assertSame('2026-10-10T18:00:03+00:00', $report->startedAt->format(DATE_ATOM));
        self::assertSame(1800, $report->durationSeconds);
        self::assertCount(2, $report->teams);
        self::assertSame('red', $report->teams[0]->color);
        self::assertSame(12, $report->teams[0]->teamId);
        self::assertSame(3, $report->teams[0]->score);
        self::assertSame('4711', $report->teams[0]->players[0]->bzid);
    }

    public function testStartTimeWithAnOffsetIsStoredAsTheSameMomentInUtc(): void
    {
        $payload = self::report();
        $payload['started_at'] = '2026-10-10T20:00:03+02:00';

        $report = $this->parser()->parseReport(self::json($payload));

        self::assertSame('2026-10-10T18:00:03+00:00', $report->startedAt->format(DATE_ATOM));
        self::assertSame('UTC', $report->startedAt->getTimezone()->getName());
    }

    public function testReportTeamMayHaveNoRecordedPlayers(): void
    {
        $payload = self::report();
        $payload['teams'][1]['players'] = [];

        self::assertSame([], $this->parser()->parseReport(self::json($payload))->teams[1]->players);
    }

    public function testMatchFinishedEarlyKeepsItsPlayedDuration(): void
    {
        // A 30-minute match finished after 15 minutes and 7 seconds is reported with what was played.
        $payload = self::report();
        $payload['duration_seconds'] = 907;

        self::assertSame(907, $this->parser()->parseReport(self::json($payload))->durationSeconds);
    }

    public function testMatchOfExactlyTheMinimumDurationCounts(): void
    {
        $payload = self::report();
        $payload['duration_seconds'] = self::MIN_DURATION;

        self::assertSame(self::MIN_DURATION, $this->parser()->parseReport(self::json($payload))->durationSeconds);
    }

    public function testMinimumDurationIsTheLeaguesRuleNotAFixedNumber(): void
    {
        $payload = self::report();
        $payload['duration_seconds'] = 600;

        self::assertSame(600, $this->parser(minDuration: 600)->parseReport(self::json($payload))->durationSeconds);
    }

    public function testMapAndRecordingAreOptional(): void
    {
        $without = $this->parser()->parseReport(self::json(self::report()));
        $with = $this->parser()->parseReport(self::json(
            ['map' => 'hix', 'recording' => '20261010-1800-official.rec'] + self::report(),
        ));

        // A match without a recording is still a match: the operator may have switched it off.
        self::assertNull($without->map);
        self::assertNull($without->recording);
        self::assertSame('hix', $with->map);
        self::assertSame('20261010-1800-official.rec', $with->recording);
    }

    public function testSideWithoutLeagueTeamHasNoTeamId(): void
    {
        $payload = self::report();
        $payload['teams'][0]['team_id'] = null;

        $report = $this->parser()->parseReport(self::json($payload));

        self::assertNull($report->teams[0]->teamId);
        self::assertSame(7, $report->teams[1]->teamId);
    }

    public function testFunMatchMayHaveNoLeagueTeamAtAll(): void
    {
        $payload = self::report();
        $payload['type'] = 'fun';
        $payload['teams'][0]['team_id'] = null;
        $payload['teams'][1]['team_id'] = null;

        $report = $this->parser()->parseReport(self::json($payload));

        self::assertSame([null, null], [$report->teams[0]->teamId, $report->teams[1]->teamId]);
    }

    #[DataProvider('provideMalformedBodies')]
    public function testBodyThatIsNotAJsonObjectIsRefused(string $body): void
    {
        try {
            $this->parser()->parseLineup($body);
            self::fail('The body should have been refused.');
        } catch (MatchApiException $exception) {
            self::assertSame('malformed_json', $exception->errorCode);
            self::assertSame(400, $exception->statusCode);
        }
    }

    public static function provideMalformedBodies(): iterable
    {
        yield 'empty body' => [''];
        yield 'not JSON' => ['type=official'];
        yield 'cut off' => ['{"type":"official",'];
        yield 'a list, not an object' => ['[1,2,3]'];
        yield 'a bare string' => ['"official"'];
        yield 'an empty list' => ['[]'];
        yield 'null' => ['null'];
    }

    #[DataProvider('provideInvalidLineups')]
    public function testInvalidLineupNamesTheField(callable $change, string $field): void
    {
        $payload = self::lineup();
        $change($payload);

        self::assertContains($field, $this->invalidFields(fn(MatchApiRequestParser $parser) => $parser->parseLineup(
            self::json($payload),
        )));
    }

    public static function provideInvalidLineups(): iterable
    {
        yield 'unknown match type' => [static function (array &$p): void { $p['type'] = 'special'; }, 'type'];
        yield 'type missing' => [static function (array &$p): void { unset($p['type']); }, 'type'];
        yield 'teams missing' => [static function (array &$p): void { unset($p['teams']); }, 'teams'];
        yield 'teams not a list' => [static function (array &$p): void { $p['teams'] = 'red'; }, 'teams'];
        yield 'only one team' => [static function (array &$p): void { array_pop($p['teams']); }, 'teams'];
        yield 'same colour twice' => [static function (array &$p): void { $p['teams'][1]['color'] = 'red'; }, 'teams'];
        yield 'rogue is not a team' => [static function (array &$p): void { $p['teams'][0]['color'] = 'rogue'; }, 'teams[0].color'];
        yield 'colour missing' => [static function (array &$p): void { unset($p['teams'][1]['color']); }, 'teams[1].color'];
        yield 'team without players' => [static function (array &$p): void { $p['teams'][0]['players'] = []; }, 'teams[0].players'];
        yield 'players missing' => [static function (array &$p): void { unset($p['teams'][0]['players']); }, 'teams[0].players'];
        yield 'player without BZID' => [static function (array &$p): void { unset($p['teams'][1]['players'][0]['bzid']); }, 'teams[1].players[0].bzid'];
        yield 'empty BZID' => [static function (array &$p): void { $p['teams'][1]['players'][0]['bzid'] = ''; }, 'teams[1].players[0].bzid'];
        yield 'BZID is not a number' => [static function (array &$p): void { $p['teams'][1]['players'][0]['bzid'] = 'match-api'; }, 'teams[1].players[0].bzid'];
        yield 'BZID as a JSON number' => [static function (array &$p): void { $p['teams'][1]['players'][0]['bzid'] = 4712; }, 'teams[1].players[0].bzid'];
        yield 'callsign too long' => [static function (array &$p): void { $p['teams'][0]['players'][0]['callsign'] = str_repeat('x', 65); }, 'teams[0].players[0].callsign'];
        yield 'player is not an object' => [static function (array &$p): void { $p['teams'][0]['players'][0] = '4711'; }, 'teams[0].players[0]'];
        yield 'BZID with a line break' => [static function (array &$p): void { $p['teams'][1]['players'][0]['bzid'] = "4712\n"; }, 'teams[1].players[0].bzid'];
        // A JSON writer that has no value for a field may send null. That is a
        // mistake to name, not a crash: a crash reads as "send again" to the game server.
        yield 'type is null' => [static function (array &$p): void { $p['type'] = null; }, 'type'];
        yield 'teams is null' => [static function (array &$p): void { $p['teams'] = null; }, 'teams'];
        yield 'a team is null' => [static function (array &$p): void { $p['teams'][0] = null; }, 'teams[0]'];
        yield 'colour is null' => [static function (array &$p): void { $p['teams'][0]['color'] = null; }, 'teams[0].color'];
        yield 'players is null' => [static function (array &$p): void { $p['teams'][0]['players'] = null; }, 'teams[0].players'];
        yield 'a player is null' => [static function (array &$p): void { $p['teams'][0]['players'][0] = null; }, 'teams[0].players[0]'];
        yield 'BZID is null' => [static function (array &$p): void { $p['teams'][1]['players'][0]['bzid'] = null; }, 'teams[1].players[0].bzid'];
    }

    #[DataProvider('provideInvalidReports')]
    public function testInvalidReportNamesTheField(callable $change, string $field): void
    {
        $payload = self::report();
        $change($payload);

        self::assertContains($field, $this->invalidFields(fn(MatchApiRequestParser $parser) => $parser->parseReport(
            self::json($payload),
        )));
    }

    public static function provideInvalidReports(): iterable
    {
        yield 'id missing' => [static function (array &$p): void { unset($p['id']); }, 'id'];
        yield 'id is not a UUID' => [static function (array &$p): void { $p['id'] = 'match-1'; }, 'id'];
        yield 'start time missing' => [static function (array &$p): void { unset($p['started_at']); }, 'started_at'];
        yield 'start time without time zone' => [static function (array &$p): void { $p['started_at'] = '2026-10-10 18:00:03'; }, 'started_at'];
        yield 'start time with fractions of a second' => [static function (array &$p): void { $p['started_at'] = '2026-10-10T18:00:03.250Z'; }, 'started_at'];
        yield 'start time as a number' => [static function (array &$p): void { $p['started_at'] = 1791655203; }, 'started_at'];
        yield 'match ends in the future' => [static function (array &$p): void { $p['started_at'] = '2026-10-10T18:50:00Z'; }, 'started_at'];
        yield 'duration missing' => [static function (array &$p): void { unset($p['duration_seconds']); }, 'duration_seconds'];
        yield 'no time played' => [static function (array &$p): void { $p['duration_seconds'] = 0; }, 'duration_seconds'];
        yield 'one second short of the minimum' => [static function (array &$p): void { $p['duration_seconds'] = self::MIN_DURATION - 1; }, 'duration_seconds'];
        yield 'duration as text' => [static function (array &$p): void { $p['duration_seconds'] = '1800'; }, 'duration_seconds'];
        yield 'duration beyond any match' => [static function (array &$p): void { $p['duration_seconds'] = 14401; }, 'duration_seconds'];
        yield 'empty map name' => [static function (array &$p): void { $p['map'] = ''; }, 'map'];
        yield 'map name too long' => [static function (array &$p): void { $p['map'] = str_repeat('x', 101); }, 'map'];
        yield 'map is not text' => [static function (array &$p): void { $p['map'] = 7; }, 'map'];
        yield 'empty recording name' => [static function (array &$p): void { $p['recording'] = ''; }, 'recording'];
        yield 'recording name too long' => [static function (array &$p): void { $p['recording'] = str_repeat('x', 256); }, 'recording'];
        yield 'only one team' => [static function (array &$p): void { array_pop($p['teams']); }, 'teams'];
        yield 'same team twice' => [static function (array &$p): void { $p['teams'][1]['team_id'] = 12; }, 'teams'];
        yield 'same colour twice' => [static function (array &$p): void { $p['teams'][1]['color'] = 'red'; }, 'teams'];
        yield 'official match without any league team' => [static function (array &$p): void {
            $p['teams'][0]['team_id'] = null;
            $p['teams'][1]['team_id'] = null;
        }, 'teams'];
        yield 'team id missing' => [static function (array &$p): void { unset($p['teams'][0]['team_id']); }, 'teams[0].team_id'];
        yield 'team id as text' => [static function (array &$p): void { $p['teams'][0]['team_id'] = '12'; }, 'teams[0].team_id'];
        yield 'team id zero' => [static function (array &$p): void { $p['teams'][0]['team_id'] = 0; }, 'teams[0].team_id'];
        yield 'score missing' => [static function (array &$p): void { unset($p['teams'][1]['score']); }, 'teams[1].score'];
        yield 'negative score' => [static function (array &$p): void { $p['teams'][1]['score'] = -1; }, 'teams[1].score'];
        yield 'score with a fraction' => [static function (array &$p): void { $p['teams'][1]['score'] = 1.5; }, 'teams[1].score'];
        yield 'players missing' => [static function (array &$p): void { unset($p['teams'][0]['players']); }, 'teams[0].players'];
        yield 'start time with a zone name' => [static function (array &$p): void { $p['started_at'] = '2026-10-10T18:00:03Europe/Berlin'; }, 'started_at'];
        yield 'score beyond what can be stored' => [static function (array &$p): void { $p['teams'][0]['score'] = 3_000_000_000; }, 'teams[0].score'];
        yield 'map name the database cannot hold' => [static function (array &$p): void { $p['map'] = "hix \u{1F3C6}"; }, 'map'];
        yield 'recording name the database cannot hold' => [static function (array &$p): void { $p['recording'] = "final \u{1F3C6}.rec"; }, 'recording'];
        yield 'id is null' => [static function (array &$p): void { $p['id'] = null; }, 'id'];
        yield 'type is null' => [static function (array &$p): void { $p['type'] = null; }, 'type'];
        yield 'start time is null' => [static function (array &$p): void { $p['started_at'] = null; }, 'started_at'];
        yield 'duration is null' => [static function (array &$p): void { $p['duration_seconds'] = null; }, 'duration_seconds'];
        yield 'teams is null' => [static function (array &$p): void { $p['teams'] = null; }, 'teams'];
        yield 'a team is null' => [static function (array &$p): void { $p['teams'][1] = null; }, 'teams[1]'];
        yield 'colour is null' => [static function (array &$p): void { $p['teams'][1]['color'] = null; }, 'teams[1].color'];
        yield 'score is null' => [static function (array &$p): void { $p['teams'][1]['score'] = null; }, 'teams[1].score'];
        yield 'players is null' => [static function (array &$p): void { $p['teams'][1]['players'] = null; }, 'teams[1].players'];
        yield 'a player is null' => [static function (array &$p): void { $p['teams'][1]['players'][0] = null; }, 'teams[1].players[0]'];
    }

    public function testObjectWithNumbersAsNamesIsStillAnObject(): void
    {
        // Not a list: it is a request with unknown fields, and the missing ones are named.
        self::assertContains('type', $this->invalidFields(fn(MatchApiRequestParser $parser) => $parser->parseLineup('{"0":1}')));
    }

    public function testEmptyObjectNamesTheMissingFields(): void
    {
        self::assertContains('teams', $this->invalidFields(fn(MatchApiRequestParser $parser) => $parser->parseLineup('{}')));
    }

    public function testClockDifferenceBetweenServersIsTolerated(): void
    {
        // The game server's clock runs two minutes ahead: the match "ends" at 19:02.
        $payload = self::report();
        $payload['started_at'] = '2026-10-10T18:32:00Z';

        self::assertSame(1800, $this->parser()->parseReport(self::json($payload))->durationSeconds);
    }

    public function testEveryMistakeIsReportedAtOnce(): void
    {
        $payload = self::report();
        unset($payload['id']);
        $payload['duration_seconds'] = 0;
        $payload['teams'][0]['score'] = -3;

        $fields = $this->invalidFields(fn(MatchApiRequestParser $parser) => $parser->parseReport(self::json($payload)));

        self::assertContains('id', $fields);
        self::assertContains('duration_seconds', $fields);
        self::assertContains('teams[0].score', $fields);
    }

    public function testSameReportHasTheSameFingerprint(): void
    {
        // What counts is the content: not the order of the players of a side, and
        // not fields this website does not know.
        $payload = self::report();
        $payload['teams'][0]['players'][] = ['bzid' => '4715', 'callsign' => 'Eve'];
        $reordered = $payload;
        $reordered['teams'][0]['players'] = array_reverse($reordered['teams'][0]['players']);
        $reordered['plugin_version'] = '1.2.0';

        self::assertSame(
            $this->parser()->parseReport(self::json($payload))->fingerprint(),
            $this->parser()->parseReport(self::json($reordered))->fingerprint(),
        );
    }

    #[DataProvider('provideChangedReports')]
    public function testChangedReportHasAnotherFingerprint(callable $change): void
    {
        $payload = ['map' => 'hix', 'recording' => 'a.rec'] + self::report();
        $changed = $payload;
        $change($changed);

        self::assertNotSame(
            $this->parser()->parseReport(self::json($payload))->fingerprint(),
            $this->parser()->parseReport(self::json($changed))->fingerprint(),
        );
    }

    public static function provideChangedReports(): iterable
    {
        yield 'another score' => [static function (array &$p): void { $p['teams'][0]['score'] = 4; }];
        yield 'another type' => [static function (array &$p): void { $p['type'] = 'fun'; }];
        yield 'another start' => [static function (array &$p): void { $p['started_at'] = '2026-10-10T18:00:04Z'; }];
        yield 'another duration' => [static function (array &$p): void { $p['duration_seconds'] = 1799; }];
        yield 'another team' => [static function (array &$p): void { $p['teams'][1]['team_id'] = 8; }];
        yield 'a side without team' => [static function (array &$p): void { $p['teams'][1]['team_id'] = null; }];
        yield 'another player' => [static function (array &$p): void { $p['teams'][1]['players'][0]['bzid'] = '4799'; }];
        yield 'sides swapped' => [static function (array &$p): void { $p['teams'] = array_reverse($p['teams']); }];
        yield 'another map' => [static function (array &$p): void { $p['map'] = 'pillbox'; }];
        yield 'no recording' => [static function (array &$p): void { unset($p['recording']); }];
    }

    /**
     * @return list<string> the fields the parser complained about
     */
    private function invalidFields(callable $parse): array
    {
        try {
            $parse($this->parser());
        } catch (MatchApiException $exception) {
            self::assertSame('validation_failed', $exception->errorCode);
            self::assertSame(422, $exception->statusCode);
            foreach ($exception->errors as $error) {
                // Every entry has the same shape: a code a plugin can act on, and a sentence.
                self::assertSame(['code', 'field', 'message'], array_keys($error));
                self::assertSame('invalid_field', $error['code']);
                self::assertNotSame('', $error['message']);
            }

            return array_column($exception->errors, 'field');
        }

        self::fail('The request should have been refused.');
    }

    private function parser(int $minDuration = self::MIN_DURATION): MatchApiRequestParser
    {
        return new MatchApiRequestParser(
            Validation::createValidator(),
            new MockClock(self::NOW),
            new MatchApiRules($minDuration),
        );
    }

    /**
     * @param array<string, mixed> $payload
     */
    private static function json(array $payload): string
    {
        return json_encode($payload, JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<string, mixed>
     */
    private static function lineup(): array
    {
        return [
            'type' => 'official',
            'teams' => [
                ['color' => 'red', 'players' => [['bzid' => '4711', 'callsign' => 'Alice']]],
                ['color' => 'green', 'players' => [['bzid' => '4712', 'callsign' => 'Bob']]],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function report(): array
    {
        return [
            'id' => self::REPORT_ID,
            'type' => 'official',
            'started_at' => '2026-10-10T18:00:03Z',
            'duration_seconds' => 1800,
            'teams' => [
                ['color' => 'red', 'team_id' => 12, 'score' => 3, 'players' => [['bzid' => '4711', 'callsign' => 'Alice']]],
                ['color' => 'green', 'team_id' => 7, 'score' => 1, 'players' => [['bzid' => '4712', 'callsign' => 'Bob']]],
            ],
        ];
    }
}
