<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\MatchEntity;
use App\Entity\MatchResultEntity;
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
 * A team plays a match at most once. The new-match form starts with the first
 * team in every row, so a referee who saves too early would store a team
 * against itself and move its rating. The page refuses that at the repeated
 * team, says how to fix it, and saves nothing.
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
        $this->entityManager = static::getContainer()->get('doctrine')->getManager();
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

        $form = $this->client->request('GET', '/matches/create')->selectButton('Create Match')->form();
        $crawler = $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([], $this->errorsOfRow($crawler, 0));
        self::assertSame([self::MESSAGE], $this->errorsOfRow($crawler, 1));
        self::assertSame($before, $matches->count([]));
    }

    public function testChangingAMatchSoATeamPlaysItselfIsRefused(): void
    {
        [$first, $second] = static::getContainer()->get(TeamRepository::class)->findBy([], ['id' => 'ASC'], 2);
        $match = $this->persistMatch($first, $second);
        $this->logInAs('referee1');

        $form = $this->client->request('GET', sprintf('/matches/%d/edit', $match->id))->selectButton('Save Changes')->form();
        $form['match_edit[results][1][team]']->select((string) $first->id);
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

        $form = $this->client->request('GET', sprintf('/matches/%d/edit', $match->id))->selectButton('Save Changes')->form();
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
        $again = $crawler->selectButton('Create Match')->form();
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
        self::assertSame(['match_edit_results_1_team'], $crawler->filter('[autofocus]')->each(
            static fn(Crawler $control): string => (string) $control->attr('id'),
        ));

        $fixed = $crawler->selectButton('Create Match')->form();
        $fixed['match_edit[results][1][team]']->select((string) $second->id);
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
        self::assertSame(['match_edit_results_1_team'], $crawler->filter('[autofocus]')->each(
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
        $fixed = $crawler->selectButton('Create Match')->form();
        $fixed['match_edit[results][1][team]']->select((string) $second->id);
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
        $form = $this->client->request('GET', '/matches/create')->selectButton('Create Match')->form();
        $form['match_edit[results][0][team]']->select((string) $first->id);
        $form['match_edit[results][0][score]'] = '3';
        $form['match_edit[results][1][team]']->select((string) $second->id);
        $form['match_edit[results][1][score]'] = '1';

        return $form;
    }

    private function newestMatch(): MatchEntity
    {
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
        return $crawler->filter('.match-result-item')->eq($row)->filter('.form-error')->each(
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
