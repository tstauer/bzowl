<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The Edit page's preview follows the typing (design/daylight README "Team
 * edit: the preview follows the typing"): a script asks this route, which
 * renders the text with the code that saves it, and shows the box. Without
 * JavaScript the box stays hidden.
 */
final class TeamDescriptionPreviewTest extends WebTestCase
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

    public function testTheEditPageHasAHiddenPreviewBox(): void
    {
        $team = $this->teamOf('teamleader1');
        $this->client->request('GET', '/login/test/teamleader1');

        $crawler = $this->client->request('GET', sprintf('/teams/%d/edit', $team->id));

        $preview = $crawler->filter('section.preview');
        self::assertCount(1, $preview);
        self::assertNotNull($preview->attr('hidden'), 'a script shows it');
        self::assertNull($preview->attr('aria-live'), 'read when the reader moves to it, not at every pause');
        self::assertSame('Preview', trim($preview->filter('h2.preview__title')->text()));
        self::assertSame('As the team page will show it, updated as you write. Nothing is saved until you press Save.', trim($preview->filter('p.preview__note')->text()));
        self::assertSame(sprintf('/teams/%d/description-preview', $team->id), $crawler->filter('[data-description-preview-url-value]')->attr('data-description-preview-url-value'));
    }

    public function testThePreviewRendersAsTheTeamPageWill(): void
    {
        $team = $this->teamOf('teamleader1');
        $this->client->request('GET', '/login/test/teamleader1');

        $crawler = $this->client->request('POST', sprintf('/teams/%d/description-preview', $team->id), ['text' => "**Summer cup** <script>alert(1)</script>\n\n### Practice"]);

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('private', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        $body = $crawler->filter('div.preview__body.user-content.team-about__description');
        self::assertSame('Summer cup', $body->filter('strong')->text());
        self::assertSame('Practice', $body->filter('h3')->text());
        self::assertStringNotContainsString('<script', $body->html());
    }

    public function testAnEmptyTextSaysTheTeamPageShowsNone(): void
    {
        $team = $this->teamOf('teamleader1');
        $this->client->request('GET', '/login/test/teamleader1');

        $crawler = $this->client->request('POST', sprintf('/teams/%d/description-preview', $team->id), ['text' => "  \n"]);

        self::assertSame('Empty, so the team page shows no description.', trim($crawler->filter('div.preview__body p.empty')->text()));
    }

    public function testOnlyWhoMayEditGetsAPreview(): void
    {
        $team = $this->teamOf('teamleader1');
        $this->client->request('GET', '/login/test/player2');

        $this->client->request('POST', sprintf('/teams/%d/description-preview', $team->id), ['text' => 'hi']);

        self::assertResponseStatusCodeSame(403);
    }

    private function teamOf(string $username): TeamEntity
    {
        $captain = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => $username]);
        self::assertInstanceOf(UserEntity::class, $captain);
        $team = new TeamEntity($captain);
        $team->name = 'preview-test-' . bin2hex(random_bytes(6));
        $captain->team = $team;
        $team->members->add($captain);
        $this->entityManager->persist($team);
        $this->entityManager->flush();

        return $team;
    }
}
