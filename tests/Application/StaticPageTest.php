<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\PathEntity;
use App\Entity\StaticPagesEntity;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Request;

/** A page from the database (rules, FAQ) looks like every other page: its title, then its text on a card. */
final class StaticPageTest extends WebTestCase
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

    public function testThePageHasItsTitleAndItsTextBelow(): void
    {
        $this->persistPage('/test-rules/', 'Rules & fair play', '<h1>Matches</h1><p>Be <b>kind</b>.</p>');

        $crawler = $this->client->request('GET', '/test-rules/');

        self::assertResponseIsSuccessful();
        self::assertPageTitleSame('Rules & fair play · BZOWL');
        self::assertSame(['Rules & fair play'], $crawler->filter('h1')->each(static fn($title): string => $title->text()));
        // The text's own headings go below the title.
        self::assertSame('<h2>Matches</h2><p>Be <b>kind</b>.</p>', trim($crawler->filter('main .card .user-content')->html()));
        self::assertSelectorNotExists('main .page-empty');
    }

    /** A text of the old website was stored as its admin sent it, with whatever that website allowed. */
    public function testAnOldPageLosesItsFormAndItsClickHandler(): void
    {
        $this->persistPage('/test-old/', 'Old page', '<p onclick="steal()">Be kind.</p><form action="https://example.com"><input name="password"></form>');

        $crawler = $this->client->request('GET', '/test-old/');

        self::assertSame('<p>Be kind.</p>', trim($crawler->filter('main .user-content')->html()));
    }

    public function testAPageWithoutATextSaysSo(): void
    {
        $this->persistPage('/test-links/', 'Links', null);

        $this->client->request('GET', '/test-links/');

        self::assertSelectorTextSame('h1', 'Links');
        self::assertSelectorTextSame('main p.page-empty', 'Nothing on this page yet.');
        self::assertSelectorNotExists('main .user-content');
    }

    public function testRulesAndFaqAreThereFromTheStart(): void
    {
        foreach (['/Rules/' => 'Rules', '/FAQ' => 'FAQ'] as $address => $title) {
            $this->client->request('GET', $address);

            self::assertResponseIsSuccessful();
            self::assertSelectorTextSame('h1', $title);
            self::assertSelectorTextSame('main p.page-empty', 'Nothing on this page yet.');
        }
    }

    public function testOnlyAdminsGetTheEditButton(): void
    {
        $this->persistPage('/test-rules/', 'Test rules', '<p>Be kind.</p>');

        $this->client->request('GET', '/test-rules/');
        self::assertSelectorNotExists('.page-actions');
        $this->client->request('GET', '/login/test/referee1');
        $this->client->request('GET', '/test-rules/');
        self::assertSelectorNotExists('.page-actions');

        $this->client->request('GET', '/login/test/admin1');
        $crawler = $this->client->request('GET', '/test-rules/');
        self::assertSame('/pages/edit/test-rules/', $crawler->filter('.page-header .page-actions a')->attr('href'));
    }

    /** Only a table or preformatted text can be wider than a phone; the keyboard scrolls it then. */
    public function testABoxThatCanScrollIsANamedTabStop(): void
    {
        $this->persistPage('/test-table/', 'Points', '<table><tr><td>Win</td></tr></table>');
        $this->persistPage('/test-words/', 'Words', '<p>Be kind.</p>');

        $box = $this->client->request('GET', '/test-table/')->filter('.league-text');
        self::assertSame(['region', 'Points', '0'], [$box->attr('role'), $box->attr('aria-label'), $box->attr('tabindex')]);
        $box = $this->client->request('GET', '/test-words/')->filter('.league-text');
        self::assertSame([null, null], [$box->attr('role'), $box->attr('tabindex')]);
    }

    public function testTheFooterLinksThePagesWithAText(): void
    {
        $this->persistPage('/Rules/', 'Rules', '<p>Be kind.</p>');
        $this->persistPage('/test-contact/', 'Contact', '<p>Write to us.</p>');
        $this->persistPage('/test-links/', 'Links', null);

        $footer = $this->client->request('GET', '/Rules/')->filter('footer nav[aria-label="League pages"]');
        self::assertSame(['Rules', 'Contact'], $footer->filter('a')->each(static fn($link): string => $link->text()));
        self::assertSame(['/Rules/', '/test-contact/'], $footer->filter('a')->each(static fn($link): ?string => $link->attr('href')));
        self::assertSame(['Rules'], $footer->filter('a[aria-current="page"]')->each(static fn($link): string => $link->text()));

        $this->client->request('GET', '/login/test/admin1');
        $footer = $this->client->request('GET', '/news')->filter('footer nav[aria-label="League pages"]');
        self::assertSame(['Rules', 'FAQ empty', 'Contact', 'Links empty'], $footer->filter('li')->each(static fn($item): string => $item->text()));
    }

    public function testWithoutATextTheFooterHasNoSuchLinks(): void
    {
        $this->client->request('GET', '/news');

        self::assertSelectorNotExists('footer nav');
    }

    #[TestWith(['error404', 1])]
    #[TestWith(['error403', 1])]
    // The page for a fault asks the database for nothing it can do without.
    #[TestWith(['error', 0])]
    public function testErrorPagesAndTheFooterLinks(string $template, int $expected): void
    {
        $this->persistPage('/Rules/', 'Rules', '<p>Be kind.</p>');
        $container = static::getContainer();
        $request = Request::create('/nowhere');
        $request->setSession($container->get('session.factory')->createSession());
        $container->get('request_stack')->push($request);

        $html = $container->get('twig')->render(sprintf('@Twig/Exception/%s.html.twig', $template));

        self::assertCount($expected, (new Crawler($html))->filter('footer nav a[href="/Rules/"]'));
    }

    private function persistPage(string $path, string $title, ?string $html): void
    {
        $this->entityManager->persist((new PathEntity())->setRequestPath($path)->setTitle($title));
        if ($html !== null) {
            $page = new StaticPagesEntity();
            $page->setPage($path);
            $page->setContent($html);
            $page->setLastModified(new DateTimeImmutable());
            $this->entityManager->persist($page);
        }
        $this->entityManager->flush();
    }
}
