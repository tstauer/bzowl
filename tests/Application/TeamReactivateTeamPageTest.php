<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Repository\TeamRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Reactivating one team, from its page (design/daylight/README.md "Team
 * reactivate"): breadcrumb, "Reactivate {team}", why a captain is needed,
 * one section "New captain" with the player picker, empty at first and
 * offering only players without a team, "Reactivate", and a quiet Cancel.
 */
final class TeamReactivateTeamPageTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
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

    public function testThePageAsksForTheNewCaptainOfThisTeam(): void
    {
        $team = $this->deactivatedTeam();
        $this->client->request('GET', '/login/test/admin1');

        $crawler = $this->client->request('GET', sprintf('/teams/%d/reactivate', $team->id));

        self::assertResponseIsSuccessful();
        self::assertSame(['Teams', $team->name], $crawler->filter('nav[aria-label="Breadcrumb"] a')->each(static fn(Crawler $a): string => trim($a->text())));
        self::assertCount(1, $crawler->filter('.page-header p.page-lede'), 'the sentence under the title looks as on every page');
        self::assertSame('Reactivate', trim($crawler->filter('nav[aria-label="Breadcrumb"] [aria-current="page"]')->text()));
        self::assertSame(sprintf('Reactivate %s', $team->name), trim($crawler->filter('h1')->text()));
        self::assertSame('A team needs a captain. Choose a player without a team; they become its first member, the others join or are invited as usual.', trim($crawler->filter('.page-header p')->text()));
        self::assertSame('New captain', trim($crawler->filter('fieldset.form-section legend')->text()));
        $select = $crawler->filter('select[name="team_reactivate_captain[captain]"]');
        self::assertSame('Captain', trim($crawler->filter(sprintf('label[for="%s"]', $select->attr('id')))->text()));
        self::assertNotNull($select->attr('required'));
        self::assertSame('player', $select->attr('data-picker'));
        self::assertCount(0, $select->filter('option[selected]:not([value=""])'), 'nobody is chosen at first');
        self::assertSame('Reactivate', trim($crawler->filter('.form-actions button.btn--primary .btn__label')->text()));
        // The button says what happens while the form is on its way (components/submit_button.html.twig).
        self::assertSame('Reactivating…', trim($crawler->filter('.form-actions button.btn--primary .btn__busy')->text()));
        self::assertSame('Everything you entered is still here.', $crawler->filter('.form-actions .send-lines')->attr('data-kept'));
        $cancel = $crawler->filter('.form-actions a.btn--quiet');
        self::assertSame(sprintf('/teams/%d/show', $team->id), $cancel->attr('href'));
    }

    public function testReactivatingMakesTheChosenPlayerItsCaptainAndFirstMember(): void
    {
        $team = $this->deactivatedTeam();
        $player = $this->teamlessPlayer();
        $this->client->request('GET', '/login/test/admin1');
        $form = $this->client->request('GET', sprintf('/teams/%d/reactivate', $team->id))->filter('form[name="team_reactivate_captain"]')->form();
        // The picker's select carries only chosen players; the browser adds the search result.
        $form->disableValidation();

        $this->client->submit($form, ['team_reactivate_captain[captain]' => (string) $player->id]);

        self::assertResponseRedirects(sprintf('/teams/%d/show', $team->id));
        $this->entityManager->clear();
        $fresh = static::getContainer()->get(TeamRepository::class)->find($team->id);
        self::assertFalse($fresh->isDeactivated);
        self::assertSame($player->id, $fresh->owner?->id);
    }

    public function testWithoutACaptainNothingIsSaved(): void
    {
        $team = $this->deactivatedTeam();
        $this->client->request('GET', '/login/test/admin1');
        $form = $this->client->request('GET', sprintf('/teams/%d/reactivate', $team->id))->filter('form[name="team_reactivate_captain"]')->form();

        $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertCount(1, $this->client->getCrawler()->filter('.form-error'));
    }

    public function testAPlayerOnATeamCannotBecomeItsCaptain(): void
    {
        $team = $this->deactivatedTeam();
        $this->client->request('GET', '/login/test/admin1');
        $form = $this->client->request('GET', sprintf('/teams/%d/reactivate', $team->id))->filter('form[name="team_reactivate_captain"]')->form();
        $onATeam = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => 'teamleader1']);
        $onATeam->team ??= static::getContainer()->get(TeamRepository::class)->findOneBy(['isDeactivated' => false]);
        $this->entityManager->flush();

        $this->client->request('POST', $form->getUri(), ['team_reactivate_captain' => ['captain' => (string) $onATeam->id] + $form->getPhpValues()['team_reactivate_captain']]);

        self::assertResponseStatusCodeSame(422);
    }

    public function testAnActiveTeamIsNotFoundHere(): void
    {
        $team = $this->deactivatedTeam();
        $team->isDeactivated = false;
        $this->entityManager->flush();
        $this->client->request('GET', '/login/test/admin1');

        $this->client->request('GET', sprintf('/teams/%d/reactivate', $team->id));

        self::assertResponseStatusCodeSame(404);
    }

    public function testOnlyAnAdminMayReactivate(): void
    {
        $team = $this->deactivatedTeam();
        $this->client->request('GET', '/login/test/player1');

        $this->client->request('GET', sprintf('/teams/%d/reactivate', $team->id));

        self::assertResponseStatusCodeSame(403);
    }

    private function deactivatedTeam(): TeamEntity
    {
        $team = new TeamEntity();
        $team->name = 'Night Shift ' . bin2hex(random_bytes(3));
        $team->isDeactivated = true;
        $this->entityManager->persist($team);
        $this->entityManager->flush();

        return $team;
    }

    private function teamlessPlayer(): UserEntity
    {
        $player = new UserEntity();
        $player->username = 'teamless-' . bin2hex(random_bytes(3));
        $this->entityManager->persist($player);
        $this->entityManager->flush();

        return $player;
    }
}
