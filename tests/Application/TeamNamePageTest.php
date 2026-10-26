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

/**
 * The player list shows "no team" for players without a team, so a team must
 * not be called that (team.reserved_names): not when it is created, and not
 * when it is renamed. The form says why, and nothing is saved.
 */
final class TeamNamePageTest extends WebTestCase
{
    private const string MESSAGE = 'This name is not allowed: &quot;no team&quot;, &quot;none&quot;, and &quot;teamless&quot; stand for players without a team.';

    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        // One kernel (and DBAL connection) across requests: the entities
        // created below live only inside the transaction rolled back on
        // teardown, so the fixture data other tests discover stays untouched.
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

    /** @return iterable<string, array{string}> */
    public static function reservedSpellings(): iterable
    {
        foreach (['no team', 'No Team', 'noteam', 'no-team', '(no team)', 'None', 'TEAMLESS', 'team-less'] as $name) {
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
        $form['team_create[owner]']->select((string) $captain->id);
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
