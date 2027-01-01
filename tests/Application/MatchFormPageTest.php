<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\MatchEntity;
use App\Entity\MatchResultEntity;
use App\Entity\ServerEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Repository\MatchRepository;
use App\Repository\MatchResultRepository;
use App\Repository\TeamRepository;
use App\Repository\UserRepository;
use DateInterval;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Form;

/**
 * A team plays a match at most once. The page refuses a repeated team, says
 * how to fix it, and saves nothing. The new-match form starts with no team
 * chosen, so a referee who saves too early is asked for each.
 *
 * The same new-match form sent twice (a double click, a retry after a lost
 * answer) stores and rates the match once: every rating after it would move
 * twice otherwise.
 */
final class MatchFormPageTest extends WebTestCase
{
    use RefusedAsAWholeAssertions;

    private const string MESSAGE = 'Choose a team other than team 1.';

    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        // One kernel (and DBAL connection) across requests: whatever the test
        // stores lives only inside the transaction rolled back on teardown.
        $this->client->disableReboot();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->entityManager->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
    }

    public function testSavingTheNewMatchFormAsItOpensIsRefused(): void
    {
        $matches = static::getContainer()->get(MatchRepository::class);
        $before = $matches->count([]);
        $this->logInAs('referee1');

        $form = $this->client->request('GET', '/matches/create')->selectButton('Save result')->form();
        $crawler = $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['Choose a team.', 'Enter the score.'], $this->errorsOfRow($crawler, 0));
        self::assertSame(['Choose a team.', 'Enter the score.'], $this->errorsOfRow($crawler, 1));
        self::assertSummaryLinks($crawler, [
            'Team 1: Choose a team.' => '#match_edit_results_0_team',
            'Score 1: Enter the score.' => '#match_edit_results_0_score',
            'Team 2: Choose a team.' => '#match_edit_results_1_team',
            'Score 2: Enter the score.' => '#match_edit_results_1_score',
        ]);
        self::assertSame($before, $matches->count([]));
    }

    public function testADrawWithoutPointsIsEntered(): void
    {
        [$first, $second] = $this->twoTeams();
        $this->logInAs('referee1');
        $form = $this->newMatchForm($first, $second);
        $form['match_edit[results][0][score]'] = '0';
        $form['match_edit[results][1][score]'] = '0';

        $this->client->submit($form);

        $match = $this->newestMatch();
        self::assertResponseRedirects(sprintf('/matches/%d/show', $match->id));
        self::assertSame([0, 0], [$match->results->first()->score, $match->results->last()->score]);
    }

    public function testAnEmptiedScoreOfAStoredMatchIsAskedFor(): void
    {
        [$first, $second] = $this->twoTeams();
        $match = $this->persistMatch($first, $second);
        $this->logInAs('referee1');
        $form = $this->client->request('GET', sprintf('/matches/%d/edit', $match->id))->selectButton('Save changes')->form();
        self::assertSame('0', $form['match_edit[results][1][score]']->getValue());
        $form['match_edit[results][1][score]'] = '';

        $crawler = $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertSummaryLinks($crawler, ['Score 2: Enter the score.' => '#match_edit_results_1_score']);
    }

    /** design/daylight page match-create-colour. */
    public function testAForgottenColorOfASideWithoutATeamIsAskedForAtTheColor(): void
    {
        [$first, $second] = $this->twoTeams();
        $this->logInAs('referee1');
        $form = $this->newMatchForm($first, $second);
        $form['match_edit[results][0][team]'] = 'none';

        $crawler = $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertSummaryLinks($crawler, ['Team color 1: Choose a color: this side has no league team.' => '#match_edit_results_0_teamColor_0']);
        self::assertSame('none', $crawler->filter('#match_edit_results_0_team option[selected]')->attr('value'), 'the choice comes back');

        $form = $crawler->selectButton('Save result')->form();
        $form['match_edit[results][0][teamColor]'] = 'red';
        $this->client->submit($form);

        $match = $this->newestMatch();
        self::assertResponseRedirects(sprintf('/matches/%d/show', $match->id));
        self::assertSame([null, 'red'], [$match->results->first()->team, $match->results->first()->teamColor]);
    }

    /** Opened and saved again, nothing about the sides changes. */
    public function testEditingKeepsASideWithoutATeam(): void
    {
        [$first, $second] = $this->twoTeams();
        $match = $this->persistMatch($first, $second);
        $match->results->first()->team = null;
        $match->results->first()->teamColor = 'red';
        $this->entityManager->flush();
        $this->logInAs('referee1');

        $crawler = $this->client->request('GET', sprintf('/matches/%d/edit', $match->id));
        self::assertSame('No league team', $crawler->filter('#match_edit_results_0_team option[selected]')->text());
        $this->client->submit($crawler->selectButton('Save changes')->form());

        self::assertResponseRedirects(sprintf('/matches/%d/show', $match->id));
        self::assertSame([null, 'red'], array_values($this->entityManager->getConnection()->fetchAssociative(
            'SELECT team_id, team_color FROM bzowl_match_result WHERE match_id = ? ORDER BY id',
            [$match->id],
        )));
    }

    /** The error of the sides as a whole stands under them and in the summary. */
    public function testAnOfficialMatchOfTwoColorsIsRefused(): void
    {
        $message = 'An official match needs at least one league team. Choose one, or make it a fun match.';
        [$first, $second] = $this->twoTeams();
        $this->logInAs('referee1');
        $form = $this->newMatchForm($first, $second);
        foreach (['red', 'green'] as $row => $color) {
            $form["match_edit[results][{$row}][team]"] = 'none';
            $form["match_edit[results][{$row}][teamColor]"] = $color;
        }

        $crawler = $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([$message], $crawler->filter('.match-sides > ul > .form-error')->each(static fn(Crawler $e): string => trim($e->text())));
        self::assertStringContainsString($message, $crawler->filter('.alert--error')->text());
        self::assertSame('Needs at least one league team.', trim($crawler->filter('.choice-card__text')->first()->text()));
    }

    public function testChangingAMatchSoATeamPlaysItselfIsRefused(): void
    {
        [$first, $second] = static::getContainer()->get(TeamRepository::class)->findBy([], ['id' => 'ASC'], 2);
        $match = $this->persistMatch($first, $second);
        $this->logInAs('referee1');

        $form = $this->client->request('GET', sprintf('/matches/%d/edit', $match->id))->selectButton('Save changes')->form();
        $form['match_edit[results][1][team]'] = (string) $first->id;
        $crawler = $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([self::MESSAGE], $this->errorsOfRow($crawler, 1));
        // The form wrote the choice into the loaded entity; the database must still hold the old team.
        $stored = $this->entityManager->getConnection()->fetchOne(
            'SELECT team_id FROM bzowl_match_result WHERE match_id = ? ORDER BY id DESC',
            [$match->id],
        );
        self::assertSame($second->id, (int) $stored);
    }

    public function testSendingTheSameNewMatchTwiceStoresAndRatesItOnce(): void
    {
        [$first, $second] = $this->twoTeams();
        $matches = static::getContainer()->get(MatchRepository::class);
        $results = static::getContainer()->get(MatchResultRepository::class);
        $before = $matches->count([]);
        $this->logInAs('referee1');
        $form = $this->newMatchForm($first, $second);

        $this->client->submit($form);
        $match = $this->newestMatch();
        self::assertResponseRedirects(sprintf('/matches/%d/show', $match->id));
        $ratingAfterTheFirst = $results->findLatestRatingForTeam($first->id);

        $this->client->submit($form);

        self::assertResponseRedirects(sprintf('/matches/%d/show', $match->id));
        self::assertSame($before + 1, $matches->count([]));
        self::assertSame($ratingAfterTheFirst, $results->findLatestRatingForTeam($first->id));
    }

    /**
     * A page restored with Back still holds the key it was sent with. Changed
     * into the next match and sent, it is no repeat: that match is stored, once.
     */
    public function testTheSameFormChangedAfterSendingStoresTheChangedMatch(): void
    {
        [$first, $second] = $this->twoTeams();
        $matches = static::getContainer()->get(MatchRepository::class);
        $before = $matches->count([]);
        $this->logInAs('referee1');
        $form = $this->newMatchForm($first, $second);
        $this->client->submit($form);
        $sent = $this->newestMatch();

        $form['match_edit[results][0][score]'] = '4';
        $this->client->submit($form);
        $changed = $this->newestMatch();
        $this->client->submit($form);

        self::assertNotSame($sent->id, $changed->id);
        self::assertResponseRedirects(sprintf('/matches/%d/show', $changed->id));
        self::assertSame($before + 2, $matches->count([]));
    }

    public function testEachNewMatchFormStoresItsOwnMatch(): void
    {
        [$first, $second] = $this->twoTeams();
        $this->logInAs('referee1');
        $one = $this->newMatchForm($first, $second);
        $two = $this->newMatchForm($first, $second);
        self::assertNotSame($this->keyOf($one), $this->keyOf($two));

        $this->client->submit($one);
        $firstMatch = $this->newestMatch();
        $this->client->submit($two);

        self::assertNotSame($firstMatch->id, $this->newestMatch()->id);
        self::assertResponseRedirects(sprintf('/matches/%d/show', $this->newestMatch()->id));
    }

    public function testTheSameKeyFromAnotherUserStoresAnotherMatch(): void
    {
        [$first, $second] = $this->twoTeams();
        $this->logInAs('referee1');
        $form = $this->newMatchForm($first, $second);
        $this->client->submit($form);
        $refereesMatch = $this->newestMatch();

        $this->logInAs('admin1');
        $this->client->submit($form);

        $adminsMatch = $this->newestMatch();
        self::assertNotSame($refereesMatch->id, $adminsMatch->id);
        self::assertSame('admin1', $adminsMatch->createdBy->username);
        self::assertSame($refereesMatch->submissionKey, $adminsMatch->submissionKey);
    }

    public function testEditingAMatchNeitherShowsNorChangesItsKey(): void
    {
        [$first, $second] = $this->twoTeams();
        $match = $this->persistMatch($first, $second);
        $match->submissionKey = str_repeat('ab', 16);
        $this->entityManager->flush();
        $this->logInAs('referee1');

        $form = $this->client->request('GET', sprintf('/matches/%d/edit', $match->id))->selectButton('Save changes')->form();
        self::assertFalse($form->has('match_edit[submissionKey]'));
        $form['match_edit[results][0][score]'] = '5';
        $this->client->submit($form);

        self::assertResponseRedirects(sprintf('/matches/%d/show', $match->id));
        self::assertSame(str_repeat('ab', 16), $this->entityManager->getConnection()->fetchOne(
            'SELECT submission_key FROM bzowl_match WHERE id = ?',
            [$match->id],
        ));
    }

    /**
     * A malformed key (or none) refuses the form, and the form comes back
     * with a new key, so sending it again stores the match.
     */
    #[DataProvider('malformedKeys')]
    public function testAMalformedKeyIsRefusedAndReplaced(mixed $key): void
    {
        [$first, $second] = $this->twoTeams();
        $matches = static::getContainer()->get(MatchRepository::class);
        $before = $matches->count([]);
        $this->logInAs('referee1');
        $values = $this->newMatchForm($first, $second)->getPhpValues();
        if ($key === null) {
            unset($values['match_edit']['submissionKey']);
        } else {
            $values['match_edit']['submissionKey'] = $key;
        }

        $crawler = $this->client->request('POST', '/matches/create', $values);

        self::assertResponseStatusCodeSame(422);
        self::assertSame($before, $matches->count([]));
        $again = $crawler->selectButton('Save result')->form();
        self::assertMatchesRegularExpression('/\A[0-9a-f]{32}\z/', $this->keyOf($again));

        $this->client->submit($again);

        self::assertSame($before + 1, $matches->count([]));
        self::assertResponseRedirects(sprintf('/matches/%d/show', $this->newestMatch()->id));
    }

    /**
     * A form refused as a whole, with no field to blame, says so at its top
     * (Daylight "Refused as a whole"): nothing was saved, what was typed
     * stays, send it again. The summary has the focus, so a screen reader
     * reads it at once.
     */
    #[DataProvider('malformedKeys')]
    public function testAMalformedKeySaysAtTheTopThatTheFormHadExpired(mixed $key): void
    {
        [$first, $second] = $this->twoTeams();
        $this->logInAs('referee1');
        $values = $this->newMatchForm($first, $second)->getPhpValues();
        if ($key === null) {
            unset($values['match_edit']['submissionKey']);
        } else {
            $values['match_edit']['submissionKey'] = $key;
        }

        $crawler = $this->client->request('POST', '/matches/create', $values);

        self::assertResponseStatusCodeSame(422);
        self::assertRefusedAsAWhole($crawler, 'match_edit');
    }

    /** The check that the form comes from this website says the same, in the same place. */
    public function testARefusedOriginCheckSaysTheSameAtTheTop(): void
    {
        [$first, $second] = $this->twoTeams();
        $matches = static::getContainer()->get(MatchRepository::class);
        $before = $matches->count([]);
        $this->logInAs('referee1');
        $form = $this->newMatchForm($first, $second);

        // A wrong Origin alone passes: the browser also sends the Referer of the page.
        $crawler = $this->client->submit($form, [], ['HTTP_SEC_FETCH_SITE' => 'cross-site']);

        self::assertResponseStatusCodeSame(422);
        self::assertRefusedAsAWhole($crawler, 'match_edit');
        self::assertSame($before, $matches->count([]));
    }

    /** Both refusals at once are one problem, said once. */
    public function testAMalformedKeyAndARefusedOriginCheckSayItOnce(): void
    {
        [$first, $second] = $this->twoTeams();
        $this->logInAs('referee1');
        $values = $this->newMatchForm($first, $second)->getPhpValues();
        $values['match_edit']['submissionKey'] = 'zz';

        $crawler = $this->client->request('POST', '/matches/create', $values, [], ['HTTP_SEC_FETCH_SITE' => 'cross-site']);

        self::assertResponseStatusCodeSame(422);
        self::assertRefusedAsAWhole($crawler, 'match_edit');
    }

    /**
     * With a field to fix as well, only the field says so and has the focus:
     * the form sent back works once the field is fixed.
     */
    public function testAMalformedKeyWithAFieldErrorShowsOnlyTheFieldError(): void
    {
        [$first, $second] = $this->twoTeams();
        $matches = static::getContainer()->get(MatchRepository::class);
        $before = $matches->count([]);
        $this->logInAs('referee1');
        $values = $this->newMatchForm($first, $first)->getPhpValues();
        $values['match_edit']['submissionKey'] = 'zz';

        $crawler = $this->client->request('POST', '/matches/create', $values);

        self::assertResponseStatusCodeSame(422);
        // The summary lists the field's message alone, never the refusal: the next send works.
        self::assertSummaryLinks($crawler, ['Team 2: ' . self::MESSAGE => '#match_edit_results_1_team']);
        self::assertStringNotContainsString(self::REFUSED, $crawler->text());
        self::assertSame([self::MESSAGE], $this->errorsOfRow($crawler, 1));
        self::assertSame(['match_edit_errors'], $crawler->filter('[autofocus]')->each(
            static fn(Crawler $control): string => (string) $control->attr('id'),
        ));

        $fixed = $crawler->selectButton('Save result')->form();
        $fixed['match_edit[results][1][team]'] = (string) $second->id;
        $this->client->submit($fixed);

        self::assertSame($before + 1, $matches->count([]));
    }

    /**
     * A row removed in the browser leaves a gap in the keys (0, 2); the summary
     * numbers the rows as they stand, as the field's own message does.
     */
    public function testTheSummaryNumbersTheRowsAsTheyStandAfterARowWasRemoved(): void
    {
        [$first] = $this->twoTeams();
        $this->logInAs('referee1');
        $values = $this->newMatchForm($first, $first)->getPhpValues();
        $values['match_edit']['results'] = [0 => $values['match_edit']['results'][0], 2 => $values['match_edit']['results'][1]];

        $crawler = $this->client->request('POST', '/matches/create', $values);

        self::assertResponseStatusCodeSame(422);
        self::assertSummaryLinks($crawler, ['Team 2: ' . self::MESSAGE => '#match_edit_results_2_team']);
    }

    /** The same for the origin check: the field's message alone. */
    public function testARefusedOriginCheckWithAFieldErrorShowsOnlyTheFieldError(): void
    {
        [$first] = $this->twoTeams();
        $this->logInAs('referee1');

        $crawler = $this->client->submit($this->newMatchForm($first, $first), [], ['HTTP_SEC_FETCH_SITE' => 'cross-site']);

        self::assertResponseStatusCodeSame(422);
        // The summary lists the field's message alone, never the refusal: the next send works.
        self::assertSummaryLinks($crawler, ['Team 2: ' . self::MESSAGE => '#match_edit_results_1_team']);
        self::assertSame([self::MESSAGE], $this->errorsOfRow($crawler, 1));
        self::assertSame(['match_edit_errors'], $crawler->filter('[autofocus]')->each(
            static fn(Crawler $control): string => (string) $control->attr('id'),
        ));
    }

    /** Editing a match prints the summary at its top too. */
    public function testARefusedOriginCheckOnTheEditFormSaysSoAtTheTop(): void
    {
        [$first, $second] = $this->twoTeams();
        $match = $this->persistMatch($first, $second);
        $this->logInAs('referee1');
        $form = $this->client->request('GET', sprintf('/matches/%d/edit', $match->id))->filter('form[name="match_edit"]')->form();

        $crawler = $this->client->submit($form, [], ['HTTP_SEC_FETCH_SITE' => 'cross-site']);

        self::assertResponseStatusCodeSame(422);
        self::assertRefusedAsAWhole($crawler, 'match_edit');
    }

    /**
     * A confirmation page has nothing to type; only the origin check can
     * refuse it, and it says so with the same text (the user chose one text).
     */
    public function testARefusedOriginCheckOnTheDeletePageSaysSoAtTheTop(): void
    {
        [$first, $second] = $this->twoTeams();
        $match = $this->persistMatch($first, $second);
        $this->logInAs('admin1');
        $form = $this->client->request('GET', sprintf('/matches/%d/delete', $match->id))->filter('form[name="match_delete"]')->form();

        $crawler = $this->client->submit($form, [], ['HTTP_SEC_FETCH_SITE' => 'cross-site']);

        self::assertResponseStatusCodeSame(422);
        self::assertRefusedAsAWhole($crawler, 'match_delete');
        self::assertNotNull(static::getContainer()->get(MatchRepository::class)->find($match->id));
    }

    /** @return iterable<string, array{mixed}> */
    public static function malformedKeys(): iterable
    {
        yield 'missing' => [null];
        yield 'empty' => [''];
        yield 'too short' => ['0123456789abcdef'];
        yield 'too long' => [str_repeat('0123456789abcdef', 640)];
        yield 'not hex' => [str_repeat('zz', 16)];
        yield 'a list' => [[str_repeat('ab', 16)]];
    }

    public function testAFormRefusedForAnotherReasonStoresTheMatchOnceWhenSentAgain(): void
    {
        [$first, $second] = $this->twoTeams();
        $matches = static::getContainer()->get(MatchRepository::class);
        $before = $matches->count([]);
        $this->logInAs('referee1');
        $form = $this->newMatchForm($first, $first);

        $crawler = $this->client->submit($form);
        self::assertResponseStatusCodeSame(422);
        $fixed = $crawler->selectButton('Save result')->form();
        $fixed['match_edit[results][1][team]'] = (string) $second->id;
        $this->client->submit($fixed);
        $match = $this->newestMatch();
        $this->client->submit($fixed);

        self::assertResponseRedirects(sprintf('/matches/%d/show', $match->id));
        self::assertSame($before + 1, $matches->count([]));
    }

    /** The key only stands for a match that exists: once deleted, the same form enters it again. */
    public function testTheSameFormAfterTheMatchWasDeletedStoresItAgain(): void
    {
        [$first, $second] = $this->twoTeams();
        $this->logInAs('referee1');
        $form = $this->newMatchForm($first, $second);
        $this->client->submit($form);
        $deleted = $this->newestMatch();
        $deletedId = $deleted->id;
        $this->entityManager->remove($deleted);
        $this->entityManager->flush();

        $this->client->submit($form);

        $again = $this->newestMatch();
        self::assertNotSame($deletedId, $again->id);
        self::assertResponseRedirects(sprintf('/matches/%d/show', $again->id));
    }

    /**
     * Two requests with the same form at the same moment both look before
     * either has stored. The database stores one; the other leads to it.
     */
    public function testTheSameFormSentAtTheSameMomentLeadsToTheMatchTheOtherRequestStored(): void
    {
        [$first, $second] = $this->twoTeams();
        $referee = $this->persona('referee1');
        $this->logInAs('referee1');
        $form = $this->newMatchForm($first, $second);
        $other = OtherRequestStoresFirst::before($this->entityManager, MatchEntity::class, 'bzowl_match', [
            'timestamp' => '2027-02-01 12:00:00',
            'duration' => '+P00Y00M00DT00H30M00S',
            'type' => 'official',
            'created_by' => $referee->id,
            'created_at' => '2027-02-01 12:00:00',
        ]);

        $this->client->submit($form);

        self::assertNotNull($other->id, 'The other request must have stored its match.');
        self::assertResponseRedirects(sprintf('/matches/%d/show', $other->id));
        self::assertSame(1, (int) $this->entityManager->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM bzowl_match WHERE submission_key = (SELECT submission_key FROM bzowl_match WHERE id = ?)',
            [$other->id],
        ));
    }

    /**
     * Symfony marks the pages of logged-in users private already; this guards
     * the HTTP caching planned for later.
     */
    public function testTheNewMatchFormIsNotForSharedCaches(): void
    {
        $this->logInAs('referee1');

        $this->client->request('GET', '/matches/create');

        self::assertResponseIsSuccessful();
        self::assertTrue($this->client->getResponse()->headers->hasCacheControlDirective('private'));
    }

    public function testARefereeEntersAMapThatWasNotPlayedYet(): void
    {
        $this->logInAs('referee1');
        $form = $this->newMatchForm(...$this->twoTeams());
        $form['match_edit[map][known]'] = '/';
        $form['match_edit[map][name]'] = 'Two Castles.bzw';

        $this->client->submit($form);
        $page = $this->client->followRedirect();

        self::assertSame('Map: Two Castles', $page->filter('.match-head__map')->text());
        self::assertSame('Two Castles', $this->newestMatch()->map);
    }

    public function testARefereeCorrectsAndTakesBackTheMap(): void
    {
        $match = $this->persistMatch(...$this->twoTeams());
        $match->map = 'HiX';
        $this->entityManager->flush();
        $this->logInAs('referee1');
        $path = sprintf('/matches/%d/edit', $match->id);

        // Nothing touched: the spelling stays, whatever other matches say.
        $form = $this->client->request('GET', $path)->selectButton('Save changes')->form();
        self::assertSame('HiX', $form['match_edit[map][known]']->getValue());
        $this->client->submit($form);
        self::assertResponseRedirects();
        self::assertSame('HiX', $this->newestMatch()->map);

        $form = $this->client->request('GET', $path)->selectButton('Save changes')->form();
        $form['match_edit[map][known]'] = '';
        $this->client->submit($form);
        self::assertResponseRedirects();
        self::assertNull($this->newestMatch()->map);
        self::assertSame('referee1', $this->newestMatch()->getLastModifiedBy()?->username);
    }

    /** Seconds nobody typed would rate it after a match entered later for the same minute. */
    public function testANewMatchForTheCurrentMinuteHasNoSeconds(): void
    {
        $this->logInAs('referee1');
        $form = $this->newMatchForm(...$this->twoTeams());
        // Not at a full minute, where the fault would not show, nor right before the next one.
        while (!\in_array((int) date('s'), range(1, 50), true)) {
            sleep(1);
        }
        $form['match_edit[timestamp]'] = gmdate('Y-m-d\TH:i');

        $this->client->submit($form);

        self::assertResponseRedirects();
        self::assertSame('00', $this->newestMatch()->timestamp->format('s'));
    }

    public function testSavingAMatchWithoutAChangeNamesNoEditor(): void
    {
        $match = $this->persistMatch(...$this->twoTeams());
        // As a game server reports it; the field shows minutes only.
        $match->timestamp = new DateTimeImmutable('2027-01-01 12:00:09 UTC');
        $this->entityManager->flush();
        $this->logInAs('referee1');

        $form = $this->client->request('GET', sprintf('/matches/%d/edit', $match->id))->selectButton('Save changes')->form();
        self::assertSame('2027-01-01T12:00', $form['match_edit[timestamp]']->getValue());
        $this->client->submit($form);

        self::assertResponseRedirects();
        $saved = $this->newestMatch();
        self::assertNull($saved->getLastModifiedBy());
        self::assertSame('12:00:09', $saved->timestamp->format('H:i:s'));
    }

    public function testARefereeChoosesAndTakesBackTheServer(): void
    {
        $server = new ServerEntity();
        $server->name = 'Form test ' . bin2hex(random_bytes(4));
        $server->owner = $server->host = 'test';
        $this->entityManager->persist($server);
        $match = $this->persistMatch(...$this->twoTeams());
        $this->entityManager->flush();
        $this->logInAs('referee1');
        $path = sprintf('/matches/%d/edit', $match->id);

        $form = $this->client->request('GET', $path)->selectButton('Save changes')->form();
        $form['match_edit[server]'] = (string) $server->id;
        $this->client->submit($form);
        self::assertSame('Server: ' . $server->name, $this->client->followRedirect()->filter('.match-head__server')->text());

        $form = $this->client->request('GET', $path)->selectButton('Save changes')->form();
        self::assertSame((string) $server->id, $form['match_edit[server]']->getValue());
        $form['match_edit[server]'] = '';
        $this->client->submit($form);
        self::assertResponseRedirects();
        self::assertNull($this->newestMatch()->server);
    }

    public function testAForgottenNameOfTheMapIsAskedForAtTheName(): void
    {
        $this->logInAs('referee1');
        $form = $this->newMatchForm(...$this->twoTeams());
        $form['match_edit[map][known]'] = '/';

        $crawler = $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertSummaryLinks($crawler, ['Name of the map: Enter the name of the map, or choose “Not known”.' => '#match_edit_map_name']);
        self::assertSame('Enter the name of the map, or choose “Not known”.', trim($crawler->filter('.match-map .form-error')->text()));
        self::assertSame('/', $crawler->filter('#match_edit_map_known option[selected]')->attr('value'));
    }

    private function keyOf(Form $form): string
    {
        return (string) $form['match_edit[submissionKey]']->getValue();
    }

    /** The new-match form for two teams, filled in and ready to send. */
    /**
     * The summary's lines are exactly these links, text => target.
     *
     * @param array<string, string> $links
     */
    private static function assertSummaryLinks(Crawler $crawler, array $links): void
    {
        $summary = $crawler->filter('.alert--error');
        self::assertSame(array_keys($links), $summary->filter('.alert__body > p:not(.alert__title)')->each(
            static fn(Crawler $line): string => trim($line->text()),
        ));
        self::assertSame(array_values($links), $summary->filter('a')->extract(['href']));
    }

    private function newMatchForm(TeamEntity $first, TeamEntity $second): Form
    {
        $form = $this->client->request('GET', '/matches/create')->selectButton('Save result')->form();
        $form['match_edit[results][0][team]'] = (string) $first->id;
        $form['match_edit[results][0][score]'] = '3';
        $form['match_edit[results][1][team]'] = (string) $second->id;
        $form['match_edit[results][1][score]'] = '1';

        return $form;
    }

    private function newestMatch(): MatchEntity
    {
        $this->entityManager->clear();
        $match = static::getContainer()->get(MatchRepository::class)->findOneBy([], ['id' => 'DESC']);
        self::assertNotNull($match);

        return $match;
    }

    /** @return array{TeamEntity, TeamEntity} */
    private function twoTeams(): array
    {
        $teams = static::getContainer()->get(TeamRepository::class)->findBy([], ['id' => 'ASC'], 2);
        self::assertCount(2, $teams, 'The test database must contain at least two teams (fixtures).');

        return [$teams[0], $teams[1]];
    }

    /** @return list<string> the errors shown inside one team's row */
    private function errorsOfRow(Crawler $crawler, int $row): array
    {
        return $crawler->filter('.match-side')->eq($row)->filter('.form-error')->each(
            static fn(Crawler $error): string => trim($error->text()),
        );
    }

    private function persistMatch(TeamEntity $first, TeamEntity $second): MatchEntity
    {
        $match = new MatchEntity($this->persona('referee1'));
        $match->timestamp = new DateTimeImmutable('2027-01-01 12:00:00');
        $match->duration = new DateInterval('PT30M');
        foreach ([$first, $second] as $team) {
            $result = new MatchResultEntity();
            $result->team = $team;
            $match->addResult($result);
        }

        $this->entityManager->persist($match);
        $this->entityManager->flush();

        return $match;
    }

    private function persona(string $username): UserEntity
    {
        $user = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => $username]);
        self::assertNotNull($user, sprintf('The test database must contain the fixture persona "%s" (DefaultUsersStory).', $username));

        return $user;
    }

    private function logInAs(string $username): void
    {
        $this->client->request('GET', '/login/test/' . $username);
        self::assertResponseRedirects('/');
    }
}
