<?php

declare(strict_types=1);

namespace App\Tests\Form\Type;

use App\Entity\MatchEntity;
use App\Entity\MatchResultEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Form\Type\MatchEditType;
use App\Repository\TeamRepository;
use App\Tests\Repository\DefaultTimezoneTrait;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactory;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormRegistry;
use Symfony\Component\Form\PreloadedExtension;

/**
 * Referees enter the match time in UTC, the league time. The field says so, and the
 * stored moment must not move when the server runs with another default zone: a
 * shifted match time is a missed match.
 *
 * A team plays a match at most once, and a side without a league team is known
 * by its color alone: it needs one, and no other side may have the same.
 */
final class MatchEditTypeTest extends KernelTestCase
{
    use DefaultTimezoneTrait;

    private FormFactoryInterface $formFactory;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->formFactory = self::getContainer()->get('form.factory');
    }

    public function testTheEnteredTimeIsStoredAsThatMomentInUtc(): void
    {
        $this->useDefaultTimezone(self::FAR_FROM_UTC);

        $match = new MatchEntity(new UserEntity());
        $form = $this->formFactory->create(MatchEditType::class, $match, ['csrf_protection' => false]);
        // Only the timestamp matters here; the other fields keep their defaults.
        $form->submit(['timestamp' => '2026-09-26T23:30'], false);

        self::assertTrue($form->get('timestamp')->isSynchronized());
        self::assertSame(
            '2026-09-26T23:30:00+00:00',
            $match->timestamp->setTimezone(new DateTimeZone('UTC'))->format('c'),
        );
    }

    public function testTheStoredMomentIsShownBackInUtc(): void
    {
        $this->useDefaultTimezone(self::FAR_FROM_UTC);

        $match = new MatchEntity(new UserEntity());
        // Loaded dates come back in the zone named UTC (DATETIME_UTC_IMMUTABLE).
        $match->timestamp = new DateTimeImmutable('2026-09-26 23:30:00', new DateTimeZone('UTC'));
        $view = $this->formFactory->create(MatchEditType::class, $match, ['csrf_protection' => false])->createView();

        self::assertSame('2026-09-26T23:30', $view['timestamp']->vars['value']);
    }

    public function testAMissingTeamIsAnErrorOfTheTeamsNotOfTheWholeForm(): void
    {
        $form = $this->formFactory->create(MatchEditType::class, new MatchEntity(new UserEntity()), ['csrf_protection' => false]);
        $form->submit(['results' => [['score' => '1']]], false);

        $messages = static fn(iterable $errors): array => array_map(static fn($error) => $error->getMessage(), [...$errors]);
        // The page shows the teams' errors in their group; the whole form's errors it never shows.
        self::assertContains('A match must have at least 2 teams.', $messages($form->get('results')->getErrors()));
        self::assertNotContains('A match must have at least 2 teams.', $messages($form->getErrors()));
    }

    public function testTheFieldSaysItIsUtc(): void
    {
        $view = $this->formFactory->create(MatchEditType::class, new MatchEntity(new UserEntity()), ['csrf_protection' => false])->createView();
        $translator = self::getContainer()->get('translator');

        self::assertSame('Date and time UTC', strip_tags($translator->trans($view['timestamp']->vars['label'])));
    }

    public function testATeamChosenTwiceIsRefusedAtTheSecondTeam(): void
    {
        [$team] = $this->fixtureTeams(1);

        $form = $this->submitResults([$team, $team]);

        self::assertFalse($form->isValid());
        self::assertSame([], $this->teamErrors($form, 0));
        self::assertSame(['Choose a team other than team 1.'], $this->teamErrors($form, 1));
    }

    public function testDifferentTeamsAreAccepted(): void
    {
        [$first, $second] = $this->fixtureTeams(2);

        $form = $this->submitResults([$first, $second]);

        self::assertTrue($form->isValid(), (string) $form->getErrors(true));
    }

    /**
     * A match can have more than two teams. Each repeat names the place where
     * its team was chosen first, so the referee knows which one to change.
     *
     * @param list<int> $order  which fixture team each row picks
     * @param array<int, string> $expected  the team error per row; rows not listed have none
     */
    #[DataProvider('repeatsAmongThreeTeams')]
    public function testEveryRepeatNamesWhereItsTeamWasChosenFirst(array $order, array $expected): void
    {
        $teams = $this->fixtureTeams(2);

        $form = $this->submitResults(array_map(static fn(int $index): TeamEntity => $teams[$index], $order));

        foreach (array_keys($order) as $row) {
            $want = isset($expected[$row]) ? [$expected[$row]] : [];
            self::assertSame($want, $this->teamErrors($form, $row), "row {$row}");
        }
    }

    /** @return iterable<string, array{list<int>, array<int, string>}> */
    public static function repeatsAmongThreeTeams(): iterable
    {
        yield 'first team again at the end' => [[0, 1, 0], [2 => 'Choose a team other than team 1.']];
        yield 'second team again at the end' => [[0, 1, 1], [2 => 'Choose a team other than team 2.']];
        yield 'one team three times' => [[0, 0, 0], [1 => 'Choose a team other than team 1.', 2 => 'Choose a team other than team 1.']];
    }

    /**
     * @param list<array{0: int|string, 1?: string}> $sides the fixture team's index, "none", or "" for a forgotten field, and the color
     * @param array<int, string> $teams the team error per row
     * @param array<int, string> $colors the color error per row
     * @param list<string> $whole the errors of the teams as a whole
     */
    #[DataProvider('sidesWithoutATeam')]
    public function testASideWithoutALeagueTeamIsKnownByItsColor(array $sides, array $teams = [], array $colors = [], array $whole = [], string $type = 'official'): void
    {
        $fixture = $this->fixtureTeams(2);

        $form = $this->submitSides(array_map(static fn(array $side): array => [
            'team' => is_int($side[0]) ? (string) $fixture[$side[0]]->id : $side[0],
            'score' => '0',
            'teamColor' => $side[1] ?? '',
        ], $sides), type: $type);

        foreach (array_keys($sides) as $row) {
            self::assertSame(isset($teams[$row]) ? [$teams[$row]] : [], $this->teamErrors($form, $row), "team {$row}");
            self::assertSame(isset($colors[$row]) ? [$colors[$row]] : [], $this->errorsOf($form->get('results')->get((string) $row)->get('teamColor')), "color {$row}");
        }
        self::assertSame($whole, $this->errorsOf($form->get('results')));
        self::assertSame([] === $teams && [] === $colors && [] === $whole, $form->isValid(), (string) $form->getErrors(true));
    }

    /** @return iterable<string, array{0: list<array{0: int|string, 1?: string}>, teams?: array<int, string>, colors?: array<int, string>, whole?: list<string>, type?: string}> */
    public static function sidesWithoutATeam(): iterable
    {
        $forgotten = 'Choose a team.';
        $missing = 'Choose a color: this side has no league team.';
        $needsATeam = 'An official match needs at least one league team. Choose one, or make it a fun match.';

        yield 'a color against a team' => [[['none', 'red'], [0]]];
        yield 'its color is missing' => [[['none'], [0, 'green']], 'colors' => [0 => $missing]];
        yield 'the team has the same color' => [[['none', 'red'], [0, 'red']], 'colors' => [1 => 'Choose a color other than team 1’s.']];
        yield 'two colors that are one' => [[[0, 'red'], ['none', 'green'], ['none', 'green']], 'colors' => [2 => 'Choose a color other than team 2’s.']];
        yield 'two league teams may share a color' => [[[0, 'red'], [1, 'red'], ['none', 'green']]];
        yield 'official without a league team' => [[['none', 'red'], ['none', 'green']], 'whole' => [$needsATeam]];
        yield 'fun without a league team' => [[['none', 'red'], ['none', 'green']], 'type' => 'fun'];
        yield 'nothing chosen' => [[[''], ['']], 'teams' => [$forgotten, $forgotten]];
        yield 'a forgotten field and a color' => [[['', 'red'], ['none', 'red']], 'teams' => [0 => $forgotten]];
    }

    /** Without a limit a match may have as many teams as the league has. */
    public function testWithoutALimitFiveTeamsAreAccepted(): void
    {
        $form = $this->submitResults($this->fixtureTeams(5));

        self::assertTrue($form->isValid(), (string) $form->getErrors(true));
        self::assertNull($form->createView()['results']->vars['attr']['data-collection-max-value'] ?? null);
    }

    /** A league may set the most teams per match (match.max_teams). */
    public function testTheLeaguesLimitRefusesMoreTeams(): void
    {
        $form = $this->submitResults($this->fixtureTeams(4), $this->factoryWithLimit(3));

        self::assertFalse($form->isValid());
        self::assertSame(['A match can have at most 3 teams.'], array_map(
            static fn(FormError $error): string => $error->getMessage(),
            [...$form->get('results')->getErrors()],
        ));
        self::assertSame(3, $form->createView()['results']->vars['attr']['data-collection-max-value']);
    }

    /**
     * A game server may report more teams than the league's limit. Correcting
     * such a match must not be refused: its own teams are its limit.
     */
    public function testAStoredMatchKeepsItsTeamsAboveTheLimit(): void
    {
        $teams = $this->fixtureTeams(4);
        $match = new MatchEntity(new UserEntity());
        foreach ($teams as $team) {
            $result = new MatchResultEntity();
            $result->team = $team;
            $match->addResult($result);
        }

        $form = $this->submitResults($teams, $this->factoryWithLimit(3), $match);

        self::assertTrue($form->isValid(), (string) $form->getErrors(true));
        self::assertSame(4, $form->createView()['results']->vars['attr']['data-collection-max-value']);
    }

    /** A league that allows two teams says so in the league's words, not the framework's. */
    public function testALimitOfTwoTeamsSaysExactlyTwo(): void
    {
        $form = $this->submitResults($this->fixtureTeams(3), $this->factoryWithLimit(2));

        self::assertSame(['A match must have exactly 2 teams.'], array_map(
            static fn(FormError $error): string => $error->getMessage(),
            [...$form->get('results')->getErrors()],
        ));
    }

    public function testALimitBelowTwoTeamsIsAMistakeInTheSettings(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new MatchEditType(1);
    }

    /** The form factory with the league's limit set, as match.max_teams would. */
    private function factoryWithLimit(int $maxTeams): FormFactoryInterface
    {
        $container = self::getContainer();

        return new FormFactory(new FormRegistry(
            [new PreloadedExtension([new MatchEditType($maxTeams)], []), $container->get('form.extension')],
            $container->get('form.resolved_type_factory'),
        ));
    }

    /** @return list<TeamEntity> */
    private function fixtureTeams(int $count): array
    {
        $teams = self::getContainer()->get(TeamRepository::class)->findBy([], ['id' => 'ASC'], $count);
        self::assertCount($count, $teams, 'the fixtures provide enough teams');

        return $teams;
    }

    /** @param list<TeamEntity> $teams one result row per team, in this order */
    private function submitResults(array $teams, ?FormFactoryInterface $factory = null, ?MatchEntity $match = null): FormInterface
    {
        return $this->submitSides(array_map(static fn(TeamEntity $team): array => ['team' => (string) $team->id, 'score' => '0'], $teams), $factory, $match);
    }

    /** @param list<array<string, string>> $sides the fields of each row */
    private function submitSides(array $sides, ?FormFactoryInterface $factory = null, ?MatchEntity $match = null, string $type = 'official'): FormInterface
    {
        $form = ($factory ?? $this->formFactory)->create(MatchEditType::class, $match ?? new MatchEntity(new UserEntity()), ['csrf_protection' => false]);
        $form->submit([
            'timestamp' => '2026-09-26T19:30',
            'duration' => '30',
            'type' => $type,
            'results' => $sides,
        ]);

        return $form;
    }

    /** @return list<string> */
    private function teamErrors(FormInterface $form, int $row): array
    {
        return $this->errorsOf($form->get('results')->get((string) $row)->get('team'));
    }

    /** @return list<string> */
    private function errorsOf(FormInterface $field): array
    {
        return array_map(static fn(FormError $error): string => $error->getMessage(), [...$field->getErrors()]);
    }
}
