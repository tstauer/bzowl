<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Repository\TeamRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The player list shows "no team" for players without a team, and a match names
 * a side without one after its color, so a team must not be called that
 * (team.reserved_names): not when it is created, and not
 * when it is renamed. The form says why, and nothing is saved.
 */
final class TeamNamePageTest extends WebTestCase
{
    private const string MESSAGE = 'This name is reserved for players and sides without a team. Choose another name.';

    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        // One kernel (and DBAL connection) across requests: the entities
        // created below live only inside the transaction rolled back on
        // teardown, so the fixture data other tests discover stays untouched.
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

    /** @return iterable<string, array{string}> */
    public static function reservedSpellings(): iterable
    {
        foreach (['no team', 'No Team', 'noteam', 'no-team', '(no team)', 'None', 'TEAMLESS', 'team-less', 'Red', 'no league team'] as $name) {
            yield $name => [$name];
        }
    }

    #[DataProvider('reservedSpellings')]
    public function testCreatingATeamWithAReservedNameIsRefused(string $name): void
    {
        $captain = $this->fixturePersona('teamleader1');
        $this->logInAsFixturePersona('teamleader1');

        $crawler = $this->client->request('GET', '/teams/create');
        self::assertResponseIsSuccessful();

        $form = $crawler->selectButton('Create team')->form();
        $form['team_create[name]'] = $name;
        $form['team_create[owner]'] = (string) $captain->id;
        $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString(self::MESSAGE, (string) $this->client->getResponse()->getContent());
        self::assertNull(static::getContainer()->get(TeamRepository::class)->findOneBy(['name' => $name]));
    }

    #[DataProvider('reservedSpellings')]
    public function testRenamingATeamToAReservedNameIsRefused(string $name): void
    {
        $team = $this->persistTeamOwnedBy('teamleader1');
        $oldName = $team->name;
        $this->logInAsFixturePersona('teamleader1');

        $crawler = $this->client->request('GET', sprintf('/teams/%d/edit', $team->id));
        self::assertResponseIsSuccessful();

        $form = $crawler->filter('form[name="team_edit"]')->form();
        $form['team_edit[name]'] = $name;
        $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString(self::MESSAGE, (string) $this->client->getResponse()->getContent());
        $this->entityManager->clear();
        self::assertSame($oldName, static::getContainer()->get(TeamRepository::class)->find($team->id)?->name);
    }

    public function testRenamingToAnOrdinaryNameStillWorks(): void
    {
        $team = $this->persistTeamOwnedBy('teamleader1');
        $newName = 'None Shall Pass ' . bin2hex(random_bytes(3));
        $this->logInAsFixturePersona('teamleader1');

        $crawler = $this->client->request('GET', sprintf('/teams/%d/edit', $team->id));
        $form = $crawler->filter('form[name="team_edit"]')->form();
        $form['team_edit[name]'] = $newName;
        $this->client->submit($form);

        self::assertResponseRedirects(sprintf('/teams/%d/show', $team->id));
        $this->entityManager->clear();
        self::assertSame($newName, static::getContainer()->get(TeamRepository::class)->find($team->id)?->name);
    }

    /**
     * The name column is unique, so a taken name used to end on an error
     * page. Here SQLite compares names exactly; MySQL also ignores case and
     * accents, so there "night shift" is taken by "Night Shift" as well.
     */
    public function testCreatingATeamWithATakenNameIsRefused(): void
    {
        $taken = $this->persistTeamWithoutCaptain();

        $this->submitCreateForm($taken->name);

        self::assertResponseStatusCodeSame(422);
        // The message names the fix (Daylight "Status in words").
        self::assertSelectorTextSame('.form-error', sprintf('“%s” is already a team. Choose another name.', $taken->name));
        self::assertCount(1, static::getContainer()->get(TeamRepository::class)->findBy(['name' => $taken->name]));
    }

    /** "Night  Shift" is stored as "Night Shift", so it is the same name. */
    public function testANameThatDiffersOnlyInSpacesIsTaken(): void
    {
        $taken = $this->persistTeamWithoutCaptain();

        $crawler = $this->submitCreateForm(str_replace(' ', '   ', $taken->name));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextSame('.form-error', sprintf('“%s” is already a team. Choose another name.', $taken->name));
        self::assertSame($taken->name, $crawler->filter('#team_create_name')->attr('value'));
    }

    public function testRenamingATeamToATakenNameIsRefused(): void
    {
        $taken = $this->persistTeamWithoutCaptain();
        $team = $this->persistTeamOwnedBy('teamleader1');
        $oldName = $team->name;

        $this->submitEditForm($team, $taken->name);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextSame('.form-error', sprintf('“%s” is already a team. Choose another name.', $taken->name));
        $this->entityManager->clear();
        self::assertSame($oldName, static::getContainer()->get(TeamRepository::class)->find($team->id)?->name);
    }

    /**
     * The team's own name is not "another team's" name. SQLite compares
     * exactly, so this only matters on MySQL, where "NIGHT SHIFT" finds the
     * team's own "Night Shift".
     */
    public function testATeamCanChangeTheCaseOfItsOwnName(): void
    {
        $team = $this->persistTeamOwnedBy('teamleader1');
        $newName = strtoupper($team->name);

        $this->submitEditForm($team, $newName);

        self::assertResponseRedirects(sprintf('/teams/%d/show', $team->id));
        $this->entityManager->clear();
        self::assertSame($newName, static::getContainer()->get(TeamRepository::class)->find($team->id)?->name);
    }

    /** An empty name, or a longer one than the column holds, used to end on an error page. */
    public function testEmptyAndTooLongNamesGetAMessageInsteadOfAnErrorPage(): void
    {
        $team = $this->persistTeamOwnedBy('teamleader1');

        $this->submitEditForm($team, '   ');
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.form-error', 'A team needs a name.');

        $this->submitEditForm($team, str_repeat('x', 51));
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.form-error', 'A team name can have at most 50 characters (this one has 51).');
    }

    private function submitCreateForm(string $name): Crawler
    {
        $captain = $this->fixturePersona('teamleader1');
        $this->logInAsFixturePersona('teamleader1');

        $form = $this->client->request('GET', '/teams/create')->selectButton('Create team')->form();
        $form['team_create[name]'] = $name;
        $form['team_create[owner]'] = (string) $captain->id;

        return $this->client->submit($form);
    }

    private function submitEditForm(TeamEntity $team, string $name): Crawler
    {
        $this->logInAsFixturePersona('teamleader1');

        $form = $this->client->request('GET', sprintf('/teams/%d/edit', $team->id))->filter('form[name="team_edit"]')->form();
        $form['team_edit[name]'] = $name;

        return $this->client->submit($form);
    }

    private function persistTeamWithoutCaptain(): TeamEntity
    {
        $team = new TeamEntity();
        $team->name = 'Night Shift ' . bin2hex(random_bytes(4));

        $this->entityManager->persist($team);
        $this->entityManager->flush();

        return $team;
    }

    private function persistTeamOwnedBy(string $personaName): TeamEntity
    {
        $captain = $this->fixturePersona($personaName);
        $team = new TeamEntity($captain);
        $team->name = 'team-name-page-' . bin2hex(random_bytes(6));
        $captain->team = $team;

        $this->entityManager->persist($team);
        $this->entityManager->flush();

        return $team;
    }

    private function fixturePersona(string $username): UserEntity
    {
        $user = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => $username]);
        self::assertNotNull($user, sprintf('The test database must contain the fixture persona "%s" (DefaultUsersStory).', $username));

        return $user;
    }

    private function logInAsFixturePersona(string $username): void
    {
        $this->client->request('GET', '/login/test/' . $username);
        self::assertResponseRedirects('/');
        $this->client->followRedirect();
    }
}
