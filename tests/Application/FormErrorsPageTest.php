<?php

declare(strict_types=1);

namespace App\Tests\Application;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * A screen reader player reported that form errors are not tied to their
 * fields. Daylight's rule "Errors at the field": the error stands right below
 * its field, then the hint; the field is marked invalid and points to the
 * error, then the hint; a group of controls is a fieldset whose error stands
 * at its end; after a refused save the first field with an error has the focus.
 */
final class FormErrorsPageTest extends WebTestCase
{
    private const string RESERVED_NAME_MESSAGE = 'This name is not allowed';

    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        // One kernel across requests, so a save that slips through is rolled back.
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

    public function testARefusedNameMarksTheFieldInvalidAndPointsToTheMessage(): void
    {
        $crawler = $this->createTeamNamed('no team');

        $field = $crawler->filter('#team_create_name');
        self::assertSame('true', $field->attr('aria-invalid'));
        $described = $this->describedBy($crawler, $field);
        self::assertNotEmpty($described);
        self::assertStringContainsString(self::RESERVED_NAME_MESSAGE, $described[0]->text());
    }

    /** The summary on top has the focus, so a screen reader starts with every problem (Daylight "Errors at the field"). */
    public function testAfterARefusedSaveTheSummaryOnTopHasTheFocus(): void
    {
        $crawler = $this->createTeamNamed('no team');

        self::assertSame(['team_create_errors'], $crawler->filter('[autofocus]')->each(fn(Crawler $n) => $n->attr('id')));
    }

    public function testAFieldWithAHintAndNoErrorPointsToTheHintOnly(): void
    {
        $this->logIn('teamleader1');
        $crawler = $this->client->request('GET', '/teams/create');

        $field = $crawler->filter('#team_create_rawDescription');
        self::assertNull($field->attr('aria-invalid'));
        self::assertSame('team_create_rawDescription_help', $field->attr('aria-describedby'));
        self::assertStringStartsWith('Up to 5,000 characters.', $crawler->filter('#team_create_rawDescription_help')->text());
        self::assertCount(0, $crawler->filter('[autofocus]'));
    }

    public function testAFieldPointsToItsErrorThenItsHintInTheOrderShown(): void
    {
        $crawler = $this->sendMatch(fn(array $match) => ['timestamp' => 'nonsense'] + $match);

        $field = $crawler->filter('#match_edit_timestamp');
        self::assertSame('true', $field->attr('aria-invalid'));
        self::assertSame('match_edit_timestamp_error1 match_edit_timestamp_help', $field->attr('aria-describedby'));
        self::assertSame(
            ['match_edit_timestamp', 'match_edit_timestamp_error1', 'match_edit_timestamp_help'],
            $this->idsInOrder($field->closest('.form-group'), ['match_edit_timestamp', 'match_edit_timestamp_error1', 'match_edit_timestamp_help']),
        );
    }

    public function testWithSeveralFieldErrorsOnlyTheSummaryHasTheFocus(): void
    {
        $crawler = $this->sendMatch(fn(array $match) => ['timestamp' => 'nonsense', 'type' => 'bogus'] + $match);

        self::assertSame(['match_edit_errors'], $crawler->filter('[autofocus]')->each(fn(Crawler $n) => $n->attr('id')));
    }

    public function testAGroupOfChoicesIsAFieldsetNamedByItsLegend(): void
    {
        $crawler = $this->sendMatch(fn(array $match) => ['type' => 'bogus'] + $match);

        $group = $crawler->filter('#match_edit_type')->closest('fieldset');
        self::assertNotNull($group);
        self::assertSame('Type', $group->filter('legend')->text());
        self::assertSame('match_edit_type_error1 match_edit_type_help', $group->attr('aria-describedby'));
        self::assertNull($group->attr('aria-invalid'));
    }

    public function testAGroupsOwnControlsCarryTheInvalidMarkAndItsErrorStandsAtItsEnd(): void
    {
        $crawler = $this->sendMatch(fn(array $match) => ['type' => 'bogus'] + $match);

        $radios = $crawler->filter('#match_edit_type input[type="radio"]');
        self::assertGreaterThan(1, $radios->count());
        self::assertSame(array_fill(0, $radios->count(), 'true'), $radios->each(fn(Crawler $n) => $n->attr('aria-invalid')));
        self::assertSame(
            ['match_edit_type', 'match_edit_type_error1', 'match_edit_type_help'],
            $this->idsInOrder($crawler->filter('#match_edit_type')->closest('fieldset'), ['match_edit_type', 'match_edit_type_error1', 'match_edit_type_help']),
        );
    }

    public function testAnErrorIsWrittenOnceAndEveryIdOnThePageIsUnique(): void
    {
        $crawler = $this->sendMatch(fn(array $match) => array_replace_recursive($match, ['duration' => ['minutes' => '99']]));

        $ids = $crawler->filter('[id]')->each(fn(Crawler $n) => $n->attr('id'));
        self::assertSame([], array_keys(array_filter(array_count_values($ids), fn(int $count) => $count > 1)));
        self::assertCount(1, $crawler->filter('#match_edit_duration')->closest('fieldset')->filter('.form-error'));
    }

    public function testTheTeamCountErrorStandsInTheTeamsGroup(): void
    {
        $crawler = $this->sendMatch(function (array $match): array {
            unset($match['results'][1]);

            return $match;
        });

        $group = $crawler->filter('[data-collection-target="list"]')->closest('fieldset');
        self::assertNotNull($group);
        $described = $this->describedBy($crawler, $group);
        self::assertNotEmpty($described);
        self::assertSame('A match must have exactly 2 teams.', $described[0]->text());
    }

    private function createTeamNamed(string $name): Crawler
    {
        $this->logIn('teamleader1');
        $crawler = $this->client->request('GET', '/teams/create');
        $form = $crawler->selectButton('Create team')->form();
        $form['team_create[name]'] = $name;
        $crawler = $this->client->submit($form);
        self::assertResponseStatusCodeSame(422);

        return $crawler;
    }

    /**
     * Sends the new-match form as a referee, with the served values changed by $change.
     *
     * @param callable(array<string, mixed>): array<string, mixed> $change
     */
    private function sendMatch(callable $change): Crawler
    {
        $this->logIn('referee1');
        $crawler = $this->client->request('GET', '/matches/create');
        $form = $crawler->filter('form[name="match_edit"]')->form();
        $values = $form->getPhpValues();
        $values['match_edit'] = $change($values['match_edit']);
        $crawler = $this->client->request('POST', $form->getUri(), $values);
        self::assertResponseStatusCodeSame(422);

        return $crawler;
    }

    /** @return list<Crawler> the elements an element's aria-describedby names, in order */
    private function describedBy(Crawler $page, Crawler $element): array
    {
        $ids = preg_split('/\s+/', trim((string) $element->attr('aria-describedby')), -1, PREG_SPLIT_NO_EMPTY);

        return array_map(function (string $id) use ($page): Crawler {
            $target = $page->filter('#' . $id);
            self::assertCount(1, $target, sprintf('aria-describedby names "%s", which is not on the page once.', $id));

            return $target;
        }, $ids ?: []);
    }

    /**
     * @param list<string> $ids
     *
     * @return list<string> those ids in document order within $scope
     */
    private function idsInOrder(?Crawler $scope, array $ids): array
    {
        self::assertNotNull($scope);

        return array_values(array_filter(
            $scope->filter('[id]')->each(fn(Crawler $n) => (string) $n->attr('id')),
            fn(string $id) => in_array($id, $ids, true),
        ));
    }

    private function logIn(string $username): void
    {
        $this->client->request('GET', '/login/test/' . $username);
        self::assertResponseRedirects('/');
        $this->client->followRedirect();
    }
}
