<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\StaticPagesEntity;
use App\Entity\StaticPageVersionEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Repository\UserRepository;
use App\Service\StaticPagesService;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\PreFlushEventArgs;
use Doctrine\ORM\Events;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/** Admins write the league's own texts: the home text, and pages such as Rules (docs/domain/static-pages.md). */
final class StaticPageEditPageTest extends WebTestCase
{
    private const string SENTENCE = 'A league website for BZFlag teams: find a team, arrange your matches, and keep score.';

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

    public function testAnAdminWritesTheRules(): void
    {
        $this->logInAs('admin1');
        $crawler = $this->client->request('GET', '/pages/edit/Rules/');

        self::assertResponseIsSuccessful();
        self::assertPageTitleSame('Edit Rules');
        self::assertSelectorTextSame('h1', 'Edit Rules');
        self::assertSame(['Pages', 'Rules', 'Edit'], $this->texts($crawler, 'nav.breadcrumb li'));
        self::assertSame('/Rules/', $crawler->filter('.form-actions a')->attr('href'));
        // Safari would otherwise restore the typed text beside a fresh version number.
        self::assertSame('off', $this->form($crawler)->attr('autocomplete'));

        $this->submit($crawler, "# Teams\n\nBe **kind**.");

        self::assertResponseRedirects('/Rules/');
        $crawler = $this->client->followRedirect();
        self::assertSame("<h2>Teams</h2>\n<p>Be <strong>kind</strong>.</p>", trim($crawler->filter('main .card .user-content')->html()));
        $form = $this->form($this->client->request('GET', '/pages/edit/Rules/'))->form();
        self::assertSame("# Teams\n\nBe **kind**.", $form['static_page_edit[rawContent]']->getValue());
    }

    public function testAnAdminWritesTheHomeTextAndEmptiesItAgain(): void
    {
        $this->logInAs('admin1');
        $crawler = $this->client->request('GET', '/pages/edit');
        self::assertSelectorTextSame('h1', 'Edit welcome text');
        self::assertSame(['Pages', 'Home', 'Edit welcome text'], $this->texts($crawler, 'nav.breadcrumb li'));

        $this->submit($crawler, 'We play **all year**.');

        self::assertResponseRedirects('/');
        self::assertSame('<p>We play <strong>all year</strong>.</p>', trim($this->client->followRedirect()->filter('.home-intro__text.user-content')->html()));

        $this->submit($this->client->request('GET', '/pages/edit'), '');

        self::assertResponseRedirects('/');
        $this->client->followRedirect();
        self::assertSelectorTextSame('p.home-intro__text', self::SENTENCE);
    }

    #[TestWith(['player1'])]
    #[TestWith(['referee1'])]
    public function testNobodyElseMay(string $persona): void
    {
        $this->logInAs($persona);

        foreach ([['GET', '/pages/edit/Rules/'], ['POST', '/pages/edit/Rules/'], ['GET', '/pages/edit'], ['POST', '/pages/edit'], ['POST', '/pages/preview'], ['GET', '/pages']] as [$method, $url]) {
            $this->client->request($method, $url, ['static_page_edit' => ['rawContent' => 'Mine now.', 'openedNumber' => '0']]);
            self::assertResponseStatusCodeSame(403, $method . ' ' . $url);
        }
        self::assertSame(0, $this->countVersions());
    }

    public function testAVisitorIsAskedToLogIn(): void
    {
        foreach ([['GET', '/pages/edit/Rules/'], ['POST', '/pages/edit/Rules/'], ['GET', '/pages']] as [$method, $url]) {
            $this->client->request($method, $url);
            self::assertResponseRedirects(message: $method . ' ' . $url);
            self::assertStringStartsWith('https://my.bzflag.org/weblogin.php', (string) $this->client->getResponse()->headers->get('Location'));
        }
    }

    public function testAnAddressThatIsNoPageIsNotFound(): void
    {
        $this->logInAs('admin1');

        $this->client->request('GET', '/pages/edit/Nowhere/');

        self::assertResponseStatusCodeSame(404);
    }

    public function testTheAddressIsFoundInAnyCaseAndSavedAsStored(): void
    {
        $this->logInAs('admin1');

        $this->submit($this->client->request('GET', '/pages/edit/rules'), 'Be kind.');

        self::assertResponseRedirects('/Rules/');
        self::assertSame('/Rules/', $this->entityManager->getConnection()->fetchOne('SELECT page FROM bzowl_static_page_version'));
    }

    public function testTheFirstEditOfAnOldTextShowsItBesideAnEmptyField(): void
    {
        $this->persistOldText('/Rules/', '<h1>Teams</h1><p>Be <b>kind</b>, see <a href="/bans">bans</a>.<form><div><table><tr><td>open');
        $this->logInAs('admin1');

        $crawler = $this->client->request('GET', '/pages/edit/Rules/');

        self::assertSame('', $this->form($crawler)->form()['static_page_edit[rawContent]']->getValue());
        self::assertStringContainsString('This text is from the old website', $crawler->filter('.alert--info')->text());
        $old = $crawler->filter('.text-edit > .text-edit__beside [role="region"]');
        self::assertSame('beside-title', $old->attr('aria-labelledby'));
        self::assertSame('0', $old->attr('tabindex'));
        self::assertSame('Teams', $old->filter('h3')->text());
        self::assertSame('_blank', $old->filter('a')->attr('target'));
        // An open tag of the old text must not swallow the rest of the page.
        self::assertCount(0, $old->filter('form'));
        self::assertCount(1, $crawler->filter('footer.site-footer'));
    }

    #[TestWith([''])]
    #[TestWith(['![Banner](/banner.png)'])]
    public function testAnOldTextIsNotReplacedByNothing(string $markdown): void
    {
        $this->persistOldText('/Rules/', '<p>Be kind.</p>');
        $this->logInAs('admin1');

        $crawler = $this->submit($this->client->request('GET', '/pages/edit/Rules/'), $markdown);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('Write the new text first. The old one stays on the page until then.', trim($crawler->filter('.form-error')->text()));
        self::assertCount(1, $crawler->filter('.alert--error a[href="#static_page_edit_rawContent"]'));
        self::assertSame('<p>Be kind.</p>', static::getContainer()->get(StaticPagesService::class)->getContent('/Rules/'));
    }

    public function testTheSecondOfTwoAdminsSeesTheOtherTextAndCanReplaceIt(): void
    {
        $this->save('/Rules/', "Be kind.\n\nBe fair.", 'admin1', 0);
        $this->logInAs('admin1');
        $opened = $this->client->request('GET', '/pages/edit/Rules/');
        $this->save('/Rules/', "Be kind.\n\nBe <fair>!", 'referee1', 1);

        $crawler = $this->submit($opened, "Be kind.\n\nBe quick.");

        self::assertResponseStatusCodeSame(409);
        self::assertSame("Be kind.\n\nBe quick.", $this->form($crawler)->form()['static_page_edit[rawContent]']->getValue());
        $notice = $crawler->filter('.alert--error');
        self::assertSame('Your text is not saved yet', $notice->filter('.alert__title')->text());
        self::assertStringContainsString('referee1 saved a newer text while you were writing.', $notice->text());
        self::assertNotNull($notice->attr('autofocus'));
        $theirs = $crawler->filter('.text-edit__beside');
        self::assertSame(['New lines', 'Lines that are gone'], $this->texts($theirs, 'dt'));
        self::assertSame(['Be <fair>!', 'Be fair.'], $this->texts($theirs, 'dd'));
        self::assertSame("Be kind.\n\nBe <fair>!", $theirs->filter('textarea[readonly]')->text(normalizeWhitespace: false));
        self::assertStringNotContainsString('quick', static::getContainer()->get(StaticPagesService::class)->getContent('/Rules/'));

        $button = $crawler->filter('form[name="static_page_edit"] button[type="submit"]');
        self::assertStringContainsString('Replace their text', $button->text());
        $this->client->submit($this->form($crawler)->form());

        self::assertResponseRedirects('/Rules/');
        self::assertSame("<p>Be kind.</p>\n<p>Be quick.</p>", static::getContainer()->get(StaticPagesService::class)->getContent('/Rules/'));
        self::assertSame(3, $this->countVersions());
    }

    public function testOnlyTheOrderChangedIsSaidInWords(): void
    {
        $this->save('/Rules/', "Be kind.\n\nBe fair.", 'admin1', 0);
        $this->logInAs('admin1');
        $opened = $this->client->request('GET', '/pages/edit/Rules/');
        $this->save('/Rules/', "Be fair.\n\nBe kind.", 'referee1', 1);

        $crawler = $this->submit($opened, 'Be quick.');

        self::assertCount(0, $crawler->filter('.text-edit__beside dt'));
        self::assertStringContainsString('No line is new or gone. The order or a repeated line changed.', $crawler->filter('.text-edit__beside')->text());
    }

    /** Both looked before either had saved; only the unique index stops the second. */
    public function testTwoSavesAtTheSameMomentOfAdminsOfOneTeam(): void
    {
        $admin = $this->persona('admin1');
        $team = new TeamEntity($admin);
        $team->name = 'two-admins-' . bin2hex(random_bytes(4));
        $admin->team = $team;
        $other = $this->persona('referee1');
        $other->team = $team;
        $this->entityManager->persist($team);
        $this->entityManager->flush();
        $otherId = $other->id;
        $this->logInAs('admin1');
        $opened = $this->client->request('GET', '/pages/edit/Rules/');

        $connection = $this->entityManager->getConnection();
        $listener = new class($connection, $otherId) {
            public bool $done = false;

            public function __construct(private readonly Connection $connection, private readonly int $authorId)
            {
            }

            public function preFlush(PreFlushEventArgs $args): void
            {
                foreach ($args->getObjectManager()->getUnitOfWork()->getScheduledEntityInsertions() as $entity) {
                    if (!$this->done && $entity instanceof StaticPageVersionEntity) {
                        $this->done = true;
                        $this->connection->insert('bzowl_static_page_version', [
                            'page' => $entity->page, 'number' => $entity->number, 'raw_content' => 'Theirs.', 'content' => '<p>Theirs.</p>',
                            'author_id' => $this->authorId, 'created_at' => '2027-03-01 18:00:00',
                        ]);
                    }
                }
            }
        };
        $this->entityManager->getEventManager()->addEventListener(Events::preFlush, $listener);

        $crawler = $this->submit($opened, 'Mine.');

        self::assertTrue($listener->done);
        self::assertResponseStatusCodeSame(409);
        self::assertStringContainsString('referee1 saved a newer text', $crawler->filter('.alert--error')->text());
        self::assertSame('Mine.', $this->form($crawler)->form()['static_page_edit[rawContent]']->getValue());
        self::assertStringContainsString($team->name, $crawler->filter('#account-menu')->text());
        self::assertCount(0, $crawler->filter('dt'), 'nothing was opened to compare with');
    }

    public function testThePreviewRendersAsSavingDoesAndSavesNothing(): void
    {
        $this->logInAs('admin1');

        $crawler = $this->client->request('POST', '/pages/preview', ['text' => "# Teams\n\nSee [bans](/bans). <script>alert(1)</script>\n\n![Map](https://i.example/map.png)"]);

        self::assertResponseIsSuccessful();
        self::assertSame('Teams', $crawler->filter('h2')->text());
        self::assertSame('_blank', $crawler->filter('a')->attr('target'));
        self::assertCount(0, $crawler->filter('script, img, html main'));
        self::assertSame('Picture not shown: “Map” from i.example. Pictures are removed when you save.', trim($crawler->filter('.preview-blocked')->text()));
        self::assertSame(0, $this->countVersions());
    }

    #[TestWith(['/pages/preview', 'Nothing to show yet.'])]
    #[TestWith(['/pages/preview?home=1', self::SENTENCE])]
    public function testThePreviewOfAnEmptyText(string $url, string $expected): void
    {
        $this->logInAs('admin1');

        $crawler = $this->client->request('POST', $url, ['text' => ' ']);

        self::assertSame($expected, trim($crawler->filter('p.empty')->text()));
    }

    /** The box that scrolls stays in the page; only its inside is replaced, so focus and position survive. */
    public function testThePreviewBoxIsANamedTabStopAndHiddenWithoutJavaScript(): void
    {
        $this->logInAs('admin1');

        $crawler = $this->client->request('GET', '/pages/edit');

        $box = $crawler->filter('[data-controller="description-preview"] [data-description-preview-target="box"]');
        self::assertNotNull($box->attr('hidden'));
        $body = $box->filter('[data-description-preview-target="body"]');
        self::assertSame(['region', 'preview-title', '0', ''], [$body->attr('role'), $body->attr('aria-labelledby'), $body->attr('tabindex'), $body->html()]);
        self::assertSame('/pages/preview?home=1', $crawler->filter('[data-description-preview-url-value]')->attr('data-description-preview-url-value'));
    }

    private function submit(Crawler $page, string $markdown): Crawler
    {
        $form = $this->form($page)->form();
        $form['static_page_edit[rawContent]'] = $markdown;

        return $this->client->submit($form);
    }

    private function form(Crawler $page): Crawler
    {
        return $page->filter('form[name="static_page_edit"]');
    }

    /** @return list<string> */
    private function texts(Crawler $crawler, string $selector): array
    {
        return $crawler->filter($selector)->each(static fn(Crawler $node): string => trim($node->text()));
    }

    private function save(string $address, string $markdown, string $author, int $openedNumber): void
    {
        static::getContainer()->get(StaticPagesService::class)->save($address, $markdown, $this->persona($author), $openedNumber);
    }

    private function countVersions(): int
    {
        return (int) $this->entityManager->getConnection()->fetchOne('SELECT COUNT(*) FROM bzowl_static_page_version');
    }

    private function persistOldText(string $address, string $html): void
    {
        $page = new StaticPagesEntity();
        $page->setPage($address);
        $page->setContent($html);
        $page->setLastModified(new DateTimeImmutable('2014-03-03 12:00:00 UTC'));
        $this->entityManager->persist($page);
        $this->entityManager->flush();
    }

    private function persona(string $username): UserEntity
    {
        return static::getContainer()->get(UserRepository::class)->findOneBy(['username' => $username]);
    }

    private function logInAs(string $username): void
    {
        $this->client->request('GET', '/login/test/' . $username);
    }
}
