<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Enum\MatchTypeEnum;
use Monolog\Handler\TestHandler;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\LoggerInterface;

/**
 * A match reported in the format from before the match API is stored like any other.
 */
final class MatchApiV0ReportTest extends MatchApiV0TestCase
{
    public function testAnOfficialMatchIsStoredWithBothTeams(): void
    {
        $red = $this->persistTeam($redPlayers = $this->twoBzids());
        $green = $this->persistTeam($greenPlayers = $this->twoBzids());

        $this->postForm($this->matchForm($redPlayers, $greenPlayers), $this->token);

        self::assertResponseIsSuccessful();
        self::assertCount(1, $this->receipts());
        $receipt = $this->receipts()[0];
        self::assertSame('20260901-1959-offi.rec', $receipt->recording);
        self::assertSame('127.0.0.1', $receipt->senderAddress);
        $match = $receipt->match;
        self::assertNotNull($match);
        self::assertSame(MatchTypeEnum::OFFICIAL, $match->type);
        [$first, $second] = $match->results->getValues();
        self::assertSame([$red, 3, 'red'], [$first->team, $first->score, $first->teamColor]);
        self::assertSame([$green, 1, 'green'], [$second->team, $second->score, $second->teamColor]);
        self::assertCount(2, $first->getParticipants());
        self::assertNotNull($first->newRating);
    }

    /**
     * The plugin sends the time at the end, and the time limit in minutes.
     */
    public function testTheStartIsTheEndMinusTheTimeLimit(): void
    {
        $this->postForm($this->ordinaryMatch(), $this->token);

        $match = $this->receipts()[0]->match;
        self::assertSame('2026-09-01 19:29:00', $match?->timestamp->format('Y-m-d H:i:s'));
        self::assertSame(30, $match->duration->i);
    }

    public function testTheMapIsKeptWhenTheServerSendsOne(): void
    {
        $this->postForm($this->ordinaryMatch(['mapPlayed' => 'hix.conf']), $this->token);

        self::assertSame('hix.conf', $this->receipts()[0]->map);
        self::assertSame('hix', $this->receipts()[0]->match?->map);
    }

    public function testAMatchWithoutARecordingIsStillAMatch(): void
    {
        $this->postForm($this->ordinaryMatch(['replayFile' => '']), $this->token);

        self::assertNull($this->receipts()[0]->recording);
    }

    /**
     * An odd name must not cost the teams their match: nobody can send it again.
     */
    public function testANameOfARecordingThatDoesNotFitIsCut(): void
    {
        $this->postForm($this->ordinaryMatch(['replayFile' => str_repeat('ä', 300) . '😀']), $this->token);

        self::assertSame(str_repeat('ä', 255), $this->receipts()[0]->recording);
    }

    public function testTheSameMatchSentTwiceIsStoredOnce(): void
    {
        $form = $this->ordinaryMatch();

        $this->postForm($form, $this->token);
        $this->postForm($form, $this->token);

        self::assertResponseStatusCodeSame(200);
        self::assertCount(1, $this->receipts());
    }

    /**
     * The form has the addresses of the players. They are nobody's business here.
     */
    public function testTheAddressesOfThePlayersAreNeitherStoredNorLogged(): void
    {
        $log = $this->recordLog();

        $this->postForm($this->ordinaryMatch(), $this->token);
        $this->postForm($this->ordinaryMatch(['duration' => '1']), $this->token);

        self::assertNotSame([], $log->getRecords());
        self::assertStringNotContainsString('198.51.100', serialize(array_map(static fn($record) => $record->toArray(), $log->getRecords())));
        self::assertStringNotContainsString('198.51.100', (string) $this->receipts()[0]->senderAddress);
    }

    /**
     * The match counts, but an admin can find out that two servers share a token.
     */
    public function testAServerWithAnotherAddressThanItsTokenIsLogged(): void
    {
        $log = $this->recordLog();

        $this->postForm($this->ordinaryMatch(['server' => 'elsewhere.example.org:5154']), $this->token);

        self::assertCount(1, $this->receipts());
        self::assertTrue($log->hasWarningThatContains('was used by a server that calls itself'));
    }

    /**
     * Two game servers that share a configuration file share a token, too.
     */
    public function testTwoServersWithOneTokenCanEndAMatchInTheSameSecond(): void
    {
        $this->postForm($this->ordinaryMatch(), $this->token);
        $this->postForm($this->ordinaryMatch(['server' => $this->server->host . ':5199', 'port' => '5199']), $this->token);

        self::assertCount(2, $this->receipts());
    }

    public function testAMatchBelowTheMinimumDurationIsRefused(): void
    {
        $this->postForm($this->ordinaryMatch(['duration' => '14']), $this->token);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([], $this->receipts());
    }

    public function testAMatchThatIsAWeekOldIsRefused(): void
    {
        $this->postForm($this->ordinaryMatch(['matchTime' => '2026-08-20 19:59:00']), $this->token);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([], $this->receipts());
    }

    /**
     * @param array<string, string> $fields
     */
    #[DataProvider('brokenForms')]
    public function testABrokenFormIsRefused(array $fields): void
    {
        $this->postForm($this->ordinaryMatch($fields), $this->token);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([], $this->receipts());
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function brokenForms(): iterable
    {
        yield 'no such kind of match' => [['matchType' => 'special']];
        yield 'no such color' => [['teamOneColor' => 'Rogue']];
        yield 'one color twice' => [['teamTwoColor' => 'Red']];
        yield 'a score below zero' => [['teamOneWins' => '-1']];
        yield 'a score that is no number' => [['teamOneWins' => '']];
        yield 'a duration that is no number' => [['duration' => 'long']];
        yield 'a day that does not exist' => [['matchTime' => '2026-02-31 19:59:00']];
        yield 'no time' => [['matchTime' => '']];
        yield 'a player who is no number' => [['teamOnePlayers' => 'abc,def']];
        yield 'a player who is no text' => [['teamOnePlayers' => "\xFF,\xFE"]];
    }

    /**
     * @param callable(self): string $guest what the list of the players has for the guest
     */
    #[DataProvider('guests')]
    public function testAGuestTurnsTheSideIntoItsColor(callable $guest): void
    {
        $members = $this->twoBzids();
        $this->persistTeam($members);
        $green = $this->persistTeam($greenPlayers = $this->twoBzids());

        $this->postForm($this->matchForm([...$members, $guest($this)], $greenPlayers), $this->token);

        $match = $this->receipts()[0]->match;
        self::assertNotNull($match);
        [$first, $second] = $match->results->getValues();
        self::assertSame([null, 'red'], [$first->team, $first->teamColor]);
        self::assertSame($green, $second->team);
        self::assertGreaterThanOrEqual(2, count($first->getParticipants()));
    }

    /**
     * @return iterable<string, array{callable(self): string}>
     */
    public static function guests(): iterable
    {
        yield 'a player without a team' => [static fn(self $test): string => (string) $test->persistPlayer($test->uniqueBzid())->bzbbId];
        yield 'a member of another team' => [static function (self $test): string {
            $test->persistTeam([$bzid = $test->uniqueBzid()]);

            return $bzid;
        }];
        yield 'a player without an account' => [static fn(self $test): string => $test->uniqueBzid()];
        // All players without a global login are one entry without a number.
        yield 'a player without a global login' => [static fn(): string => ''];
    }

    public function testAnOfficialMatchWithoutALeagueTeamBecomesAFunMatch(): void
    {
        $red = [$this->persistPlayer($this->uniqueBzid()), $this->persistPlayer($this->uniqueBzid())];
        $green = [$this->persistPlayer($this->uniqueBzid()), $this->persistPlayer($this->uniqueBzid())];
        $bzids = static fn(array $players): array => array_map(static fn($player): string => (string) $player->bzbbId, $players);

        $this->postForm($this->matchForm($bzids($red), $bzids($green)), $this->token);

        $match = $this->receipts()[0]->match;
        self::assertSame(MatchTypeEnum::FUN, $match?->type);
        self::assertCount(2, $match->results->getValues()[0]->getParticipants());
    }

    public function testATeamCannotPlayAnOfficialMatchAgainstItself(): void
    {
        [$first, $second] = $this->twoBzids();
        $this->persistTeam([$first, $second]);

        $this->postForm($this->matchForm([$first], [$second]), $this->token);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([], $this->receipts());
    }

    /**
     * A training match. The colors tell the sides apart, the team does not.
     */
    public function testATeamThatPlaysAFunMatchAgainstItselfShowsItsColors(): void
    {
        $team = [...$this->twoBzids(), ...$this->twoBzids()];
        $this->persistTeam($team);

        $this->postForm($this->matchForm([$team[0], $team[1]], [$team[2], $team[3]], ['matchType' => 'fm']), $this->token);

        $match = $this->receipts()[0]->match;
        self::assertNotNull($match);
        [$first, $second] = $match->results->getValues();
        self::assertSame([null, 'red', null, 'green'], [$first->team, $first->teamColor, $second->team, $second->teamColor]);
    }

    /**
     * The plugin reports a fun match somebody cancelled like one that was played to
     * its end. Nobody has played long enough then, so its lists are empty.
     */
    public function testACancelledFunMatchWithoutPlayersIsNotStored(): void
    {
        $this->postForm($this->matchForm([], [], ['matchType' => 'fm']), $this->token);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([], $this->receipts());
    }

    public function testAFunMatchNeedsTwoPlayersOnEachSide(): void
    {
        $this->persistTeam($two = $this->twoBzids());
        $this->persistTeam([$one = $this->uniqueBzid()]);

        $this->postForm($this->matchForm($two, [$one], ['matchType' => 'fm']), $this->token);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([], $this->receipts());
    }

    public function testAnOfficialMatchNeedsAPlayerOnEachSide(): void
    {
        $this->persistTeam($red = $this->twoBzids());

        $this->postForm($this->matchForm($red, []), $this->token);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([], $this->receipts());
    }

    public function testAnOfficialMatchOfOneAgainstOneIsStored(): void
    {
        $this->persistTeam([$red = $this->uniqueBzid()]);
        $this->persistTeam([$green = $this->uniqueBzid()]);

        $this->postForm($this->matchForm([$red], [$green]), $this->token);

        self::assertCount(1, $this->receipts());
    }

    private function recordLog(): TestHandler
    {
        $log = new TestHandler();
        static::getContainer()->get(LoggerInterface::class)->pushHandler($log);

        return $log;
    }

    /**
     * @param array<string, string> $change
     *
     * @return array<string, string>
     */
    private function ordinaryMatch(array $change = []): array
    {
        $this->persistTeam($red = $this->twoBzids());
        $this->persistTeam($green = $this->twoBzids());

        return $this->matchForm($red, $green, $change);
    }
}
