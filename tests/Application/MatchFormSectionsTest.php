<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\MatchEntity;
use App\Entity\MatchResultEntity;
use App\Entity\UserEntity;
use App\Enum\UserStatusEnum;
use App\Repository\TeamRepository;
use App\Repository\UserRepository;
use DateInterval;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Entering and editing a match in sections: when, type, and one per team
 * (design/daylight page match-create).
 */
final class MatchFormSectionsTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->entityManager = static::getContainer()->get('doctrine')->getManager();
        $this->entityManager->beginTransaction();
        $this->client->request('GET', '/login/test/referee1');
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
    }

    public function testTheHeadOfANewMatch(): void
    {
        $crawler = $this->client->request('GET', '/matches/create');

        self::assertSame(['Matches', 'New match'], self::texts($crawler->filter('nav.breadcrumb li')));
        self::assertSame('Enter a match result', trim($crawler->filter('main h1')->text()));
        self::assertCount(1, $crawler->selectButton('Save result'));
    }

    public function testTheHeadOfAnEditedMatch(): void
    {
        $match = $this->persistMatch(30);
        $crawler = $this->client->request('GET', sprintf('/matches/%d/edit', $match->id));

        self::assertSame(['Matches', 'Match #' . $match->id, 'Edit'], self::texts($crawler->filter('nav.breadcrumb li')));
        self::assertSame(['/matches', sprintf('/matches/%d/show', $match->id)], $crawler->filter('nav.breadcrumb a')->extract(['href']));
        self::assertSame('Edit match #' . $match->id, trim($crawler->filter('main h1')->text()));
    }

    /** @return iterable<string, array{bool}> */
    public static function forms(): iterable
    {
        yield 'new' => [false];
        yield 'edit' => [true];
    }

    #[DataProvider('forms')]
    public function testTheSections(bool $edit): void
    {
        $crawler = $this->form($edit);

        self::assertSame(
            ['When', 'Type', 'Team 1', 'Team 2'],
            self::texts($crawler->filter('form[name="match_edit"] .form-section > legend')),
        );
        self::assertCount(1, $crawler->filter('.form-section')->eq(0)->filter('#match_edit_timestamp'));
        self::assertCount(1, $crawler->filter('.form-section')->eq(0)->filter('#match_edit_duration'));
        foreach ([0, 1] as $row) {
            self::assertCount(1, $crawler->filter('.form-section')->eq(2 + $row)->filter(sprintf('#match_edit_results_%d_score', $row)));
        }
    }

    #[DataProvider('forms')]
    public function testTheTypeIsTwoCards(bool $edit): void
    {
        $crawler = $this->form($edit);

        self::assertSame(['Official match', 'Fun match'], self::texts($crawler->filter('.choice-card__title')));
        self::assertSame(
            ['Counts toward the team and player ratings.', 'Just for fun — ratings stay untouched.'],
            self::texts($crawler->filter('.choice-card__text')),
        );
        self::assertSame('Changing the type of an existing match recalculates all later ratings.', trim($crawler->filter('#match_edit_type_help')->text()));
    }

    /** A match has two teams, so nothing can be added or removed. */
    #[DataProvider('forms')]
    public function testNoButtonsForMoreTeams(bool $edit): void
    {
        self::assertCount(0, $this->form($edit)->filter('[data-action^="collection#"]'));
    }

    public function testTheDurationsOfANewMatch(): void
    {
        $crawler = $this->form(false);

        self::assertSame(['15 minutes', '20 minutes', '30 minutes', '45 minutes'], self::texts($crawler->filter('#match_edit_duration option')));
        self::assertSame('30', $crawler->filter('#match_edit_duration option[selected]')->attr('value'));
    }

    /**
     * Servers report matches of any length. The form must offer the match's
     * own: else correcting a score saved the first length of the list, and
     * the rating with it.
     */
    public function testCorrectingAScoreKeepsAnUnusualDuration(): void
    {
        $match = $this->persistMatch(48);

        $crawler = $this->client->request('GET', sprintf('/matches/%d/edit', $match->id));
        self::assertSame(
            ['15 minutes', '20 minutes', '30 minutes', '45 minutes', '48 minutes'],
            self::texts($crawler->filter('#match_edit_duration option')),
        );
        $form = $crawler->filter('form[name="match_edit"]')->form();
        $form['match_edit[results][0][score]'] = '5';
        $this->client->submit($form);

        self::assertResponseRedirects(sprintf('/matches/%d/show', $match->id));
        self::assertSame('+P00Y00M00DT00H48M00S', $this->storedDuration($match));
    }

    /** Servers count in seconds; the form shows minutes and must not round the match. */
    public function testASavedDurationKeepsItsSeconds(): void
    {
        $match = $this->persistMatch(29, new DateInterval('PT29M40S'));

        $this->client->submit($this->client->request('GET', sprintf('/matches/%d/edit', $match->id))->filter('form[name="match_edit"]')->form());

        self::assertSame('+P00Y00M00DT00H29M40S', $this->storedDuration($match));
    }

    public function testAnotherDurationIsSaved(): void
    {
        $match = $this->persistMatch(48);
        $form = $this->client->request('GET', sprintf('/matches/%d/edit', $match->id))->filter('form[name="match_edit"]')->form();
        $form['match_edit[duration]']->select('45');
        $this->client->submit($form);

        self::assertSame('+P00Y00M00DT00H45M00S', $this->storedDuration($match));
    }

    /** "PT1H30M" is 90 minutes, not 30. */
    public function testAnHourAndAHalfStaysAnHourAndAHalf(): void
    {
        $match = $this->persistMatch(90, new DateInterval('PT1H30M'));

        $crawler = $this->client->request('GET', sprintf('/matches/%d/edit', $match->id));
        self::assertSame('90', $crawler->filter('#match_edit_duration option[selected]')->attr('value'));
        $this->client->submit($crawler->filter('form[name="match_edit"]')->form());

        self::assertSame('+P00Y00M00DT01H30M00S', $this->storedDuration($match));
    }

    public function testTheTeamColorIsAChoiceOfTheGamesColors(): void
    {
        $crawler = $this->form(false);

        $group = $crawler->filter('#match_edit_results_0_teamColor')->closest('fieldset');
        self::assertNotNull($group);
        self::assertSame('Team color optional', trim($group->filter('legend')->text()));
        self::assertSame(['Red', 'Green', 'Blue', 'Purple', 'Rogue'], self::texts($group->filter('.color-choice')));
        self::assertSame(['red', 'green', 'blue', 'purple', 'rogue'], $group->filter('.color-choice .team-dot')->extract(['data-color']));
        self::assertSame(array_fill(0, 5, 'radio'), $group->filter('input')->extract(['type']));
        self::assertCount(0, $group->filter('input[checked]'));
    }

    /** @return iterable<string, array{?string, list<string>, ?string}> */
    public static function storedColors(): iterable
    {
        $colors = ['Red', 'Green', 'Blue', 'Purple', 'Rogue'];
        yield 'one of the game' => ['blue', $colors, 'Blue'];
        yield 'none recorded' => [null, $colors, null];
        // Typed by hand before there was a choice.
        yield 'in other letters' => ['RED', $colors, 'Red'];
        yield 'another word' => ['orange', [...$colors, 'Orange'], 'Orange'];
    }

    /** @param list<string> $choices */
    #[DataProvider('storedColors')]
    public function testSavingAMatchKeepsItsTeamColor(?string $stored, array $choices, ?string $checked): void
    {
        $match = $this->persistMatch(30, color: $stored);

        $crawler = $this->client->request('GET', sprintf('/matches/%d/edit', $match->id));
        $group = $crawler->filter('#match_edit_results_0_teamColor');
        self::assertSame($choices, self::texts($group->filter('.color-choice')));
        self::assertSame($checked === null ? [] : [$checked], self::texts($group->filter('.color-choice:has(input[checked])')));
        $this->client->submit($crawler->filter('form[name="match_edit"]')->form());

        self::assertResponseRedirects(sprintf('/matches/%d/show', $match->id));
        $saved = $this->entityManager->getConnection()->fetchOne('SELECT team_color FROM bzowl_match_result WHERE match_id = ? ORDER BY id', [$match->id]);
        self::assertSame($stored === null ? null : strtolower($stored), $saved === null ? null : strtolower((string) $saved));
    }

    /** The page carries the chosen players only, never the whole league. */
    public function testThePlayersAreSearchedNotListed(): void
    {
        $crawler = $this->form(false);

        $players = $crawler->filter('#match_edit_results_0_participants');
        self::assertSame('player', $players->attr('data-picker'));
        self::assertCount(0, $players->filter('option'));
        self::assertSame('Only needed for player ratings and disputes.', trim($crawler->filter('#match_edit_results_0_participants_help')->text()));
    }

    /**
     * A player who left since stays on the matches they played: the search
     * does not find them, but correcting a score must not drop them.
     */
    public function testAPlayerWhoLeftStaysOnTheMatch(): void
    {
        $match = $this->persistMatch(30);
        $left = new UserEntity();
        $left->username = 'left-since-' . bin2hex(random_bytes(4));
        $left->status = UserStatusEnum::DELETED;
        $this->entityManager->persist($left);
        $match->results->first()->addParticipant($left);
        $this->entityManager->flush();

        $crawler = $this->client->request('GET', sprintf('/matches/%d/edit', $match->id));
        self::assertSame([$left->username], self::texts($crawler->filter('#match_edit_results_0_participants option[selected]')));
        $form = $crawler->filter('form[name="match_edit"]')->form();
        $form['match_edit[results][0][score]'] = '5';
        $this->client->submit($form);

        self::assertResponseRedirects(sprintf('/matches/%d/show', $match->id));
        self::assertSame(1, $this->participations($match));
    }

    public function testAPlayerWhoLeftCannotBeAdded(): void
    {
        $match = $this->persistMatch(30);
        $left = new UserEntity();
        $left->username = 'left-since-' . bin2hex(random_bytes(4));
        $left->status = UserStatusEnum::DELETED;
        $this->entityManager->persist($left);
        $this->entityManager->flush();
        $values = $this->client->request('GET', sprintf('/matches/%d/edit', $match->id))->filter('form[name="match_edit"]')->form()->getPhpValues();
        $values['match_edit']['results'][0]['participants'] = [(string) $left->id];

        $this->client->request('POST', sprintf('/matches/%d/edit', $match->id), $values);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->participations($match));
    }

    private function participations(MatchEntity $match): int
    {
        return (int) $this->entityManager->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM bzowl_match_participation p JOIN bzowl_match_result r ON p.match_result_id = r.id WHERE r.match_id = ?',
            [$match->id],
        );
    }

    private function form(bool $edit): Crawler
    {
        $crawler = $this->client->request('GET', $edit ? sprintf('/matches/%d/edit', $this->persistMatch(30)->id) : '/matches/create');
        self::assertResponseIsSuccessful();

        return $crawler;
    }

    private function persistMatch(int $minutes, ?DateInterval $duration = null, ?string $color = null): MatchEntity
    {
        $referee = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => 'referee1']);
        self::assertNotNull($referee);
        $match = new MatchEntity($referee);
        $match->timestamp = new DateTimeImmutable('2027-01-01 12:00:00');
        $match->duration = $duration ?? new DateInterval(sprintf('PT%dM', $minutes));
        foreach (static::getContainer()->get(TeamRepository::class)->findBy([], ['id' => 'ASC'], 2) as $team) {
            $result = new MatchResultEntity();
            $result->team = $team;
            $result->teamColor = $color;
            $match->addResult($result);
        }
        $this->entityManager->persist($match);
        $this->entityManager->flush();

        return $match;
    }

    private function storedDuration(MatchEntity $match): string
    {
        return (string) $this->entityManager->getConnection()->fetchOne('SELECT duration FROM bzowl_match WHERE id = ?', [$match->id]);
    }

    /** @return list<string> */
    private static function texts(Crawler $nodes): array
    {
        return $nodes->each(static fn(Crawler $node): string => trim($node->text()));
    }
}
