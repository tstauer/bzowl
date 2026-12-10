<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\TeamEntity;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Editing a team, as the reference page team-edit draws it
 * (design/daylight/README.md "Team edit").
 */
final class TeamEditPageTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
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

    public function testTheBreadcrumbLeadsBackToTheTeam(): void
    {
        $crawler = $this->editPage();
        $team = $this->team();

        $crumbs = $crawler->filter('nav.breadcrumb li');
        self::assertSame(['Teams', $team->name, 'Edit'], $crumbs->each(static fn(Crawler $li): string => trim($li->text())));
        self::assertSame(
            ['/teams', sprintf('/teams/%d/show', $team->id)],
            $crawler->filter('nav.breadcrumb a')->each(static fn(Crawler $a): ?string => $a->attr('href')),
        );
        self::assertSame('page', $crumbs->last()->filter('[aria-current]')->attr('aria-current'));
    }

    public function testTheTitleNamesTheTeam(): void
    {
        $crawler = $this->editPage();

        self::assertSame(['Edit ' . $this->team()->name], $crawler->filter('h1')->each(static fn(Crawler $h): string => trim($h->text())));
    }

    private ?TeamEntity $team = null;

    private function editPage(): Crawler
    {
        $this->client->request('GET', '/login/test/teamleader1');
        self::assertResponseRedirects('/');

        $crawler = $this->client->request('GET', sprintf('/teams/%d/edit', $this->team()->id));
        self::assertResponseIsSuccessful();

        return $crawler;
    }

    /**
     * A team of teamleader1's own, with them as its captain and member.
     */
    private function team(): TeamEntity
    {
        if ($this->team === null) {
            $captain = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => 'teamleader1']);
            self::assertNotNull($captain, 'The test database must contain the fixture persona "teamleader1".');
            $this->team = new TeamEntity($captain);
            $this->team->name = 'team-edit-page-' . bin2hex(random_bytes(4));
            $this->team->members->add($captain);
            $captain->team = $this->team;
            $this->entityManager->persist($this->team);
            $this->entityManager->flush();
        }

        return $this->team;
    }
}
