<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\MatchEntity;
use App\Entity\MatchResultEntity;
use App\Entity\ServerEntity;
use App\Entity\UserEntity;
use App\Enum\UserStatusEnum;
use App\Form\Type\MatchEditType;
use App\Repository\TeamRepository;
use App\Repository\UserRepository;
use DateInterval;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Form\FormFactory;
use Symfony\Component\Form\FormRegistry;
use Symfony\Component\Form\PreloadedExtension;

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
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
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
            ['Time, server, and map', 'Type', 'Team 1', 'Team 2'],
            self::texts($crawler->filter('form[name="match_edit"] .form-section > legend')),
        );
        // A text field would open no calendar, and no date picker on a phone.
        self::assertCount(1, $crawler->filter('.form-section')->eq(0)->filter('input[type="datetime-local"]#match_edit_timestamp'));
        self::assertCount(1, $crawler->filter('.form-section')->eq(0)->filter('#match_edit_duration'));
        self::assertSame(['Map optional', 'Name of the map'], self::texts($crawler->filter('.form-section')->eq(0)->filter('.match-map label')));
        self::assertSame(['Server optional'], self::texts($crawler->filter('.form-section')->eq(0)->filter('.match-server label')));
        self::assertCount(2, $crawler->filter('[id^="match_edit_map_"]:is(select, input)'));
        foreach ([0, 1] as $row) {
            self::assertCount(1, $crawler->filter('.form-section')->eq(2 + $row)->filter(sprintf('#match_edit_results_%d_score', $row)));
        }
    }

    public function testANewMatchStartsWithoutAServerAndOffersTheLeaguesOwn(): void
    {
        foreach (['ZZ last', 'AA first'] as $name) {
            $server = new ServerEntity();
            $server->name = $name;
            $server->owner = 'test';
            $server->host = strtolower($name[0]) . '.example.org';
            $this->entityManager->persist($server);
        }
        $this->entityManager->flush();

        $field = $this->form(edit: false)->filter('#match_edit_server');

        self::assertCount(0, $field->filter('option[selected]'));
        $offered = self::texts($field->filter('option'));
        self::assertSame('Not known', $offered[0]);
        self::assertSame(['AA first', 'ZZ last'], array_values(array_intersect($offered, ['ZZ last', 'AA first'])));
    }

    public function testANewMatchStartsWithoutAMapAndOffersThoseOfEarlierMatches(): void
    {
        $this->persistMatch(30)->map = 'Pillbox';
        $this->persistMatch(30)->map = 'hix';
        $this->entityManager->flush();

        $map = $this->form(edit: false)->filter('#match_edit_map_known');

        self::assertCount(0, $map->filter('option[selected]'));
        $offered = self::texts($map->filter('option'));
        self::assertSame(['Not known', 'Another map…'], [$offered[0], end($offered)]);
        self::assertSame(['hix', 'Pillbox'], array_values(array_intersect($offered, ['Pillbox', 'hix'])));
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

    /**
     * Teams are added and removed by the script (design/daylight "Matches:
     * more than two teams in the form"). Its buttons come hidden, so a page
     * without it shows none that do nothing; without a limit there is no
     * maximum.
     */
    #[DataProvider('forms')]
    public function testTheTeamButtonsWaitForTheScript(bool $edit): void
    {
        $crawler = $this->form($edit);

        $form = $crawler->filter('form[name="match_edit"]');
        self::assertSame('collection', $form->attr('data-controller'));
        self::assertSame('2', $form->attr('data-collection-min-value'));
        self::assertNull($form->attr('data-collection-max-value'));
        $add = $form->filter('[data-action="collection#addItem"]');
        self::assertSame(['Add a team'], self::texts($add));
        self::assertNotNull($add->attr('hidden'));
        $remove = $form->filter('[data-action="collection#removeItem"]');
        self::assertSame(['Remove team 1', 'Remove team 2'], self::texts($remove));
        self::assertSame(['', ''], $remove->each(static fn(Crawler $button): ?string => $button->attr('hidden')));
        self::assertSame(['button', 'button'], $remove->extract(['type']));
    }

    /** An added team is a section like the others, named and removable. */
    public function testAnAddedTeamIsLikeTheOthers(): void
    {
        $prototype = new Crawler((string) $this->form(false)->filter('form[name="match_edit"]')->attr('data-collection-prototype-value'));

        self::assertCount(1, $prototype->filter('fieldset.match-side[data-collection-index="__name__"]'));
        self::assertCount(1, $prototype->filter('select[name="match_edit[results][__name__][team]"]'));
        self::assertSame(['Remove team'], self::texts($prototype->filter('[data-action="collection#removeItem"]')));
    }

    /** @return iterable<string, array{int, int, string}> sides, those without a league team, the text */
    public static function officialCards(): iterable
    {
        yield 'two teams' => [2, 0, 'Counts toward the team and player ratings.'];
        yield 'three teams' => [3, 0, 'Counts toward the season standings. Matches with more than two teams are not rated.'];
        yield 'a team and a color' => [2, 1, 'Counts only for the ratings of the players you enter, as one side has no league team.'];
        yield 'two teams and a color' => [3, 1, 'Does not count toward ratings or the season standings.'];
        yield 'two colors' => [2, 2, 'Needs at least one league team.'];
    }

    /** The official card says what a match of these sides counts toward; the script swaps it. */
    #[DataProvider('officialCards')]
    public function testTheOfficialCard(int $sides, int $colors, string $text): void
    {
        $match = $this->persistMatch(30, teams: $sides);
        foreach ($match->results->slice(0, $colors) as $i => $side) {
            $side->team = null;
            $side->teamColor = ['red', 'green'][$i];
        }
        $this->entityManager->flush();
        $crawler = $this->client->request('GET', sprintf('/matches/%d/edit', $match->id));

        $official = $crawler->filter('.choice-card__text')->first();
        self::assertSame($text, trim($official->text()));
        self::assertSame(['countText', 'status'], [$official->attr('data-collection-target'), $official->attr('role')]);
        self::assertSame('Just for fun — ratings stay untouched.', trim($crawler->filter('.choice-card__text')->eq(1)->text()));
        self::assertSame(
            array_column(iterator_to_array(self::officialCards(), false), 2),
            array_values(json_decode((string) $crawler->filter('form[name="match_edit"]')->attr('data-collection-texts-value'), true, flags: JSON_THROW_ON_ERROR)),
        );
        self::assertCount($sides > 2 ? $sides : 2, $crawler->filter('[data-action="collection#removeItem"]'));
    }

    /** Our messages at the fields, not the browser's own bubbles. */
    public function testTheBrowserLeavesTheErrorsToThePage(): void
    {
        self::assertNotNull($this->form(false)->filter('form[name="match_edit"]')->attr('novalidate'));
    }

    /** The list of teams is the same for every side, so it is read once. */
    #[DataProvider('sideCounts')]
    public function testTheTeamsAreReadOncePerForm(int $sides): void
    {
        $match = $this->persistMatch(30, teams: $sides);
        $this->entityManager->clear();
        $queries = static::getContainer()->get('doctrine.debug_data_holder');
        $queries->reset();

        $this->client->request('GET', sprintf('/matches/%d/edit', $match->id));

        self::assertResponseIsSuccessful();
        self::assertCount(1, array_filter($queries->getData()['default'], static fn(array $query): bool => preg_match('/ FROM bzowl_team \w+$/', $query['sql']) === 1));
    }

    /** @return iterable<string, array{int}> */
    public static function sideCounts(): iterable
    {
        yield 'two sides' => [2];
        yield 'four sides' => [4];
    }

    /** A form sent back keeps the teams that were sent, and the card says so. */
    public function testANewMatchOfThreeTeamsSentBackSaysWhatItCountsToward(): void
    {
        $team = static::getContainer()->get(TeamRepository::class)->findOneBy([], ['id' => 'ASC']);
        $values = $this->form(false)->filter('form[name="match_edit"]')->form()->getPhpValues();
        $values['match_edit']['results'][2] = ['team' => (string) $team->id, 'score' => '1'];

        $crawler = $this->client->request('POST', '/matches/create', $values);

        self::assertResponseStatusCodeSame(422);
        self::assertCount(3, $crawler->filter('.match-side'));
        self::assertSame('Counts toward the season standings. Matches with more than two teams are not rated.', trim($crawler->filter('.choice-card__text')->first()->text()));
    }

    /**
     * A league may set the most teams per match. At that limit only the line
     * is left (the script hides "Add a team"); below it the line waits hidden.
     */
    public function testAtTheLeaguesLimitOnlyTheLineIsLeft(): void
    {
        $container = static::getContainer();
        $factory = new FormFactory(new FormRegistry(
            [new PreloadedExtension([new MatchEditType(3)], []), $container->get('form.extension')],
            $container->get('form.resolved_type_factory'),
        ));
        $render = static fn(MatchEntity $match): Crawler => new Crawler($container->get('twig')->render('pages/match/_form.html.twig', [
            'form' => $factory->create(MatchEditType::class, $match, ['csrf_protection' => false])->createView(),
            'label' => 'Save changes',
            'cancel' => '/matches',
        ]));

        $atTheLimit = $render($this->persistMatch(30, teams: 3));
        self::assertSame('3', $atTheLimit->filter('form')->attr('data-collection-max-value'));
        $line = $atTheLimit->filter('[data-collection-target="limit"]');
        self::assertSame('A match can have at most 3 teams.', trim($line->text()));
        self::assertNull($line->attr('hidden'));

        $below = $render($this->persistMatch(30));
        self::assertSame('', $below->filter('[data-collection-target="limit"]')->attr('hidden'));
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
        $form['match_edit[duration]'] = '45';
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
        self::assertSame('Team color', trim($group->filter('legend')->text()));
        self::assertSame('Optional for a league team. Without one, the color is the side’s name.', trim($group->filter('.form-help')->text()));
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

    private function persistMatch(int $minutes, ?DateInterval $duration = null, ?string $color = null, int $teams = 2): MatchEntity
    {
        $referee = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => 'referee1']);
        self::assertNotNull($referee);
        $match = new MatchEntity($referee);
        $match->timestamp = new DateTimeImmutable('2027-01-01 12:00:00');
        $match->duration = $duration ?? new DateInterval(sprintf('PT%dM', $minutes));
        foreach (static::getContainer()->get(TeamRepository::class)->findBy([], ['id' => 'ASC'], $teams) as $team) {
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
