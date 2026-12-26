<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Repository\MatchReportRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

/**
 * The old plugin shows an answer that is text to everyone in the game, line by
 * line, whatever it had asked for. JSON it reads and keeps to itself. So a match
 * is answered with sentences, and a player who joins never with one.
 */
final class MatchApiV0AnswerTest extends MatchApiV0TestCase
{
    public function testAStoredMatchIsAnsweredWithItsResultAndTheRatings(): void
    {
        [$red, $green] = $this->postAMatchOfTwoTeams();

        [$first, $second] = $this->receipts()[0]->match?->results->getValues() ?? [];
        self::assertSame(
            [
                sprintf('Match saved: %s 3, %s 1.', $red->name, $green->name),
                sprintf('%s: rating %d (%+d)', $red->name, $first->newRating, $first->newRating - $first->oldRating),
                sprintf('%s: rating %d (%+d)', $green->name, $second->newRating, $second->newRating - $second->oldRating),
            ],
            explode("\n", $this->chat()),
        );
        self::assertGreaterThan($first->oldRating, $first->newRating);
    }

    public function testTheChatSaysWhoWasNotRecorded(): void
    {
        $this->persistTeam($green = $this->twoBzids());
        $this->persistTeam($red = $this->twoBzids());
        $unknown = $this->uniqueBzid();

        $this->postForm($this->matchForm([...$red, $unknown], $green), $this->token);

        self::assertStringContainsString('Not recorded, no account on the website: BZID ' . $unknown, $this->chat());
    }

    public function testTheChatSaysWhyAnOfficialMatchCountsAsAFunMatch(): void
    {
        $this->postForm($this->matchForm($this->twoBzids(), $this->twoBzids()), $this->token);

        $chat = $this->chat();
        self::assertStringContainsString('Match saved: Red 3, Green 1.', $chat);
        self::assertStringContainsString('It counts as a fun match:', $chat);
    }

    public function testAMatchThatWasStoredBeforeIsNotAnnouncedAgain(): void
    {
        $this->persistTeam($red = $this->twoBzids());
        $this->persistTeam($green = $this->twoBzids());
        $form = $this->matchForm($red, $green);
        $this->postForm($form, $this->token);

        $this->postForm($form, $this->token);

        self::assertSame('This match was saved before. Nothing has changed.', $this->chat());
    }

    /**
     * A player changed teams between two copies of one report. The match is
     * stored, and nobody should enter it a second time.
     */
    public function testAMatchThatWasReportedDifferentlyBeforeIsNotCalledLost(): void
    {
        $this->persistTeam($red = $this->twoBzids());
        $this->persistTeam($green = $this->twoBzids());
        $form = $this->matchForm($red, $green);
        $this->postForm($form, $this->token);

        $form['teamOneWins'] = '4';
        $this->postForm($form, $this->token);

        self::assertStringStartsWith('This match was reported before.', $this->chat());
        self::assertStringNotContainsString('NOT saved', $this->chat());
    }

    public function testARefusedMatchIsAnsweredWithTheReason(): void
    {
        $this->persistTeam($red = $this->twoBzids());
        $this->persistTeam($green = $this->twoBzids());

        $this->postForm($this->matchForm($red, $green, ['duration' => '10']), $this->token);

        self::assertStringStartsWith('The match was NOT saved.', $this->chat());
        self::assertStringContainsString('A match counts from 900 seconds on', $this->chat());
    }

    public function testAWrongTokenIsAnsweredWithASentenceAfterAMatch(): void
    {
        $this->postForm($this->matchForm($this->twoBzids(), $this->twoBzids()), str_repeat('0', 64));

        self::assertResponseStatusCodeSame(401);
        self::assertStringStartsWith('The match was NOT saved.', $this->chat());
        self::assertStringContainsString('token', $this->chat());
    }

    public function testAMatchIsRefusedWithASentenceUntilTheOldFormatIsSwitchedOn(): void
    {
        $this->enabled = false;

        $this->postForm($this->matchForm($this->twoBzids(), $this->twoBzids()), $this->token);

        self::assertStringStartsWith('The match was NOT saved.', $this->chat());
        self::assertStringContainsString('does not take reports from this version of the plugin', $this->chat());
        self::assertSame([], $this->receipts());
    }

    /**
     * The address the servers used on the website before this one, when nobody set it here.
     */
    public function testAMatchSentToAnotherAddressOfTheApiIsNotLostInSilence(): void
    {
        $this->postForm($this->matchForm($this->twoBzids(), $this->twoBzids()), null, '/api/oldAddress');

        self::assertStringStartsWith('The match was NOT saved.', $this->chat());
    }

    public function testAFailureOfTheWebsiteIsAnsweredWithASentence(): void
    {
        $this->persistTeam($red = $this->twoBzids());
        $this->persistTeam($green = $this->twoBzids());
        $broken = $this->createStub(MatchReportRepository::class);
        $broken->method('findOneBy')->willThrowException(new RuntimeException('secret table name'));
        static::getContainer()->set(MatchReportRepository::class, $broken);

        $this->postForm($this->matchForm($red, $green), $this->token);

        self::assertResponseStatusCodeSame(500);
        self::assertStringStartsWith('The match was NOT saved.', $this->chat());
        self::assertStringNotContainsString('secret', $this->chat());
    }

    /**
     * The game cuts a line of the chat at 127 bytes.
     */
    public function testNoLineIsLongerThanTheChatShows(): void
    {
        $unknown = array_map(fn(): string => $this->uniqueBzid(), range(1, 30));

        $this->postForm($this->matchForm($unknown, $this->twoBzids()), $this->token);

        $lines = explode("\n", $this->chat());
        self::assertGreaterThan(3, count($lines));
        foreach ($lines as $line) {
            self::assertLessThanOrEqual(127, strlen($line));
            self::assertNotSame('', $line);
        }
    }

    public function testAPlayerJoiningTheServerGetsTheNameOfTheirTeam(): void
    {
        $team = $this->persistTeam([$bzid = $this->uniqueBzid()]);

        $this->postForm(['query' => 'teamNameQuery', 'apiVersion' => '1', 'teamPlayers' => $bzid], $this->token);

        self::assertSame(['bzid' => $bzid, 'team' => $team->name], $this->quietAnswer());
    }

    /**
     * An empty name tells the plugin that a player has left their team.
     */
    public function testAPlayerWithoutATeamGetsAnEmptyName(): void
    {
        $bzid = (string) $this->persistPlayer($this->uniqueBzid())->bzbbId;

        $this->postForm(['query' => 'teamNameQuery', 'apiVersion' => '1', 'teamPlayers' => $bzid], $this->token);

        self::assertSame(['bzid' => $bzid, 'team' => ''], $this->quietAnswer());
    }

    public function testAPlayerWithABrokenNumberHasNoTeam(): void
    {
        $this->postForm(['query' => 'teamNameQuery', 'apiVersion' => '1', 'teamPlayers' => "\xFF"], $this->token);

        self::assertResponseIsSuccessful();
        self::assertSame(['bzid' => '', 'team' => ''], $this->quietAnswer());
    }

    /**
     * With a sentence here, everyone would read it each time somebody joins.
     */
    #[DataProvider('serversWithoutAccess')]
    public function testWithoutAccessNothingIsShownWhenAPlayerJoins(bool $enabled, string $path): void
    {
        $this->enabled = $enabled;

        $this->postForm(['query' => 'teamNameQuery', 'apiVersion' => '1', 'teamPlayers' => '1'], str_repeat('0', 64), $path);

        self::assertSame([], $this->quietAnswer());
        self::assertSame('{}', $this->client->getResponse()->getContent());
    }

    /**
     * @return iterable<string, array{bool, string}>
     */
    public static function serversWithoutAccess(): iterable
    {
        yield 'a wrong token' => [true, self::PATH];
        yield 'the old format is off' => [false, self::PATH];
        yield 'another address' => [true, '/api/oldAddress'];
    }

    public function testAStartingServerGetsTheNamesOfAllTeams(): void
    {
        $first = $this->persistTeam($bzids = $this->twoBzids());
        $gone = $this->persistTeam([$this->uniqueBzid()]);
        $gone->isDeactivated = true;
        $this->entityManager->flush();

        $this->postForm(['query' => 'teamDump', 'apiVersion' => '1'], $this->token);

        $teams = array_column($this->quietAnswer()['teamDump'], 'members', 'team');
        self::assertEqualsCanonicalizing($bzids, explode(',', $teams[$first->name]));
        self::assertArrayNotHasKey($gone->name, $teams);
    }

    /**
     * No player is there yet when a server starts, and the plugin writes the
     * sentence into the log of the server, where its operator looks first.
     */
    public function testAStartingServerWithAWrongTokenIsTold(): void
    {
        $this->postForm(['query' => 'teamDump', 'apiVersion' => '1'], str_repeat('0', 64));

        self::assertStringContainsString('token', $this->chat());
    }

    /**
     * @return array<string, mixed>
     */
    private function quietAnswer(): array
    {
        $response = $this->client->getResponse();
        self::assertSame('application/json', $response->headers->get('Content-Type'));

        return json_decode((string) $response->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @return array{\App\Entity\TeamEntity, \App\Entity\TeamEntity}
     */
    private function postAMatchOfTwoTeams(): array
    {
        $red = $this->persistTeam($redPlayers = $this->twoBzids());
        $green = $this->persistTeam($greenPlayers = $this->twoBzids());
        $this->postForm($this->matchForm($redPlayers, $greenPlayers), $this->token);

        return [$red, $green];
    }
}
