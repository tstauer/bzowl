<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\MatchEntity;
use App\Entity\MatchResultEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Repository\TeamRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Team form pages (edit / deactivate / delete): cancel returns to the team
 * detail page the flow was entered from, and the deactivate page carries its
 * own copy. The delete and deactivate routes redirect into each other
 * depending on match history, so the two flows must stay distinguishable on
 * screen — the pre-split deactivate page showed "Delete team" copy,
 * including a "cannot be undone" claim that is false for a deactivation.
 */
final class TeamFormPageTest extends WebTestCase
{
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

    /**
     * The persisted team's leader is not a member of it, so joining is the
     * page's main action and editing steps back to secondary.
     */
    public function testTeamShowHasBreadcrumbAndOnePrimaryAction(): void
    {
        $team = $this->persistTeamOwnedBy('teamleader1');

        $this->logInAsFixturePersona('teamleader1');

        $crawler = $this->client->request('GET', sprintf('/teams/%d/show', $team->id));

        self::assertResponseIsSuccessful();
        $crumb = $crawler->filter('nav.breadcrumb a');
        self::assertSame('/teams', $crumb->attr('href'));
        self::assertSame($team->name, $crawler->filter('nav.breadcrumb [aria-current="page"]')->text());
        // The actions sit in the page head and load in a lazy frame.
        $frame = $crawler->filter('.team-head.has-page-actions turbo-frame[loading="lazy"]');
        self::assertSame(sprintf('/teams/%d/actions', $team->id), $frame->attr('src'));

        $crawler = $this->client->request('GET', (string) $frame->attr('src'));
        self::assertResponseIsSuccessful();
        $primary = $crawler->filter('.page-actions .btn--primary');
        self::assertCount(1, $primary, 'one primary action per page');
        self::assertSame(sprintf('/teams/%d/join', $team->id), $primary->attr('href'));
        $edit = $crawler->filter(sprintf('.page-actions a[href="/teams/%d/edit"]', $team->id));
        self::assertStringContainsString('btn--secondary', (string) $edit->attr('class'));
    }

    public function testCancelOnTeamEditReturnsToTeamShow(): void
    {
        $team = $this->persistTeamOwnedBy('teamleader1');

        $this->logInAsFixturePersona('teamleader1');

        $crawler = $this->client->request('GET', sprintf('/teams/%d/edit', $team->id));

        self::assertResponseIsSuccessful();
        // A quiet link, as the reference's team edit page (TeamEditPageTest).
        $cancelLink = $crawler->filter('.form-actions a.btn--quiet');
        self::assertCount(1, $cancelLink);
        self::assertSame(sprintf('/teams/%d/show', $team->id), $cancelLink->attr('href'));
    }

    public function testCancelOnTeamDeleteReturnsToTeamShow(): void
    {
        $team = $this->persistTeamOwnedBy('teamleader1');

        $this->logInAsFixturePersona('teamleader1');

        $crawler = $this->client->request('GET', sprintf('/teams/%d/delete', $team->id));

        // Only teams without match history reach this page (the deactivate
        // route is its counterpart for teams with history), so the copy must
        // stay delete-specific here.
        self::assertResponseIsSuccessful();
        self::assertSame(sprintf('Delete %s?', $team->name), trim($crawler->filter('h1')->text()));
        $cancelLink = $crawler->filter('.form-actions a.btn--quiet');
        self::assertCount(1, $cancelLink);
        self::assertSame(sprintf('/teams/%d/show', $team->id), $cancelLink->attr('href'));
    }

    public function testTeamDeactivatePageCarriesDeactivateCopy(): void
    {
        $team = $this->persistTeamOwnedBy('teamleader1');
        $this->persistMatchFor($team);

        $this->logInAsFixturePersona('teamleader1');

        $crawler = $this->client->request('GET', sprintf('/teams/%d/deactivate', $team->id));

        // Match history routes this flow to the deactivate page — with its
        // own heading, button, and cancel target, not the delete page's copy.
        self::assertResponseIsSuccessful();
        self::assertSame(sprintf('Deactivate %s?', $team->name), trim($crawler->filter('h1')->text()));
        self::assertSame(sprintf('Deactivate %s', $team->name), trim($crawler->filter('.form-actions button.btn--danger .btn__label')->text()));
        $cancelLink = $crawler->filter('.form-actions a.btn--quiet');
        self::assertCount(1, $cancelLink);
        self::assertSame(sprintf('/teams/%d/show', $team->id), $cancelLink->attr('href'));
    }

    /**
     * Legacy bz-owl stored whatever description was posted, empty included.
     * Symfony fields are required by default, so the textarea carried the HTML
     * required attribute and a team without a description could not be saved
     * from the browser, not even to hand over its captaincy.
     */
    public function testTeamDescriptionIsOptionalOnCreateAndEdit(): void
    {
        $team = $this->persistTeamOwnedBy('teamleader1');

        $this->logInAsFixturePersona('teamleader1');

        $crawler = $this->client->request('GET', '/teams/create');
        self::assertResponseIsSuccessful();
        self::assertNull($crawler->filter('textarea#team_create_rawDescription')->attr('required'));

        $crawler = $this->client->request('GET', sprintf('/teams/%d/edit', $team->id));
        self::assertResponseIsSuccessful();
        self::assertNull($crawler->filter('textarea#team_edit_rawDescription')->attr('required'));
    }

    /**
     * Regression: an empty description reverse-transforms to null, which the
     * non-nullable TeamEntity::$rawDescription rejected with a 500.
     */
    public function testTeamCanBeCreatedWithoutDescription(): void
    {
        $captain = $this->fixturePersona('teamleader1');
        $name = 'team-form-page-test-' . bin2hex(random_bytes(6));

        $this->logInAsFixturePersona('teamleader1');

        $crawler = $this->client->request('GET', '/teams/create');
        self::assertResponseIsSuccessful();

        $form = $crawler->selectButton('Create team')->form();
        $form['team_create[name]'] = $name;
        $form['team_create[owner]'] = (string) $captain->id;
        $form['team_create[rawDescription]'] = '';
        $this->client->submit($form);

        $team = static::getContainer()->get(TeamRepository::class)->findOneBy(['name' => $name]);
        self::assertNotNull($team, 'The team must be created');
        self::assertResponseRedirects(sprintf('/teams/%d/show', $team->id));
        self::assertSame('', $team->rawDescription);
    }

    /**
     * A description shows no pictures (the user, 2026-11-26): saving removes
     * one, and the team page shows the text without it. Its headings stand
     * below "About the team".
     */
    public function testTheTeamPageShowsTheDescriptionWithoutItsPicture(): void
    {
        $captain = $this->fixturePersona('teamleader1');
        $name = 'team-form-page-test-' . bin2hex(random_bytes(6));
        $this->logInAsFixturePersona('teamleader1');

        $crawler = $this->client->request('GET', '/teams/create');
        $form = $crawler->selectButton('Create team')->form();
        $form['team_create[name]'] = $name;
        $form['team_create[owner]'] = (string) $captain->id;
        $form['team_create[rawDescription]'] = "# Who we are\n\nCapture the flag since 2019.\n\n![Our crest](https://i.imgur.example/crest.png)";
        $this->client->submit($form);
        $crawler = $this->client->followRedirect();

        $description = $crawler->filter('.team-about__description');
        self::assertCount(1, $description);
        self::assertSame('Who we are', $description->filter('h3')->text());
        self::assertSame('Capture the flag since 2019.', trim($description->filter('p')->text()));
        self::assertCount(0, $description->filter('img'));
    }

    private function persistTeamOwnedBy(string $personaName): TeamEntity
    {
        $team = new TeamEntity($this->fixturePersona($personaName));
        $team->name = 'team-form-page-test-' . bin2hex(random_bytes(6));

        $this->entityManager->persist($team);
        $this->entityManager->flush();

        return $team;
    }

    /**
     * Minimal match history entry: one result row for the team is enough for
     * hasMatches() to route the flow to the deactivate page.
     */
    private function persistMatchFor(TeamEntity $team): void
    {
        $match = new MatchEntity($this->fixturePersona('referee1'));
        $result = new MatchResultEntity();
        $result->team = $team;
        $match->addResult($result);

        $this->entityManager->persist($match);
        $this->entityManager->flush();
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
