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
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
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
        self::assertPageTitleSame('Edit Rules · BZOWL');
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

    /** The note promises: as the page will show it. */
    public function testOnlyTheHomeTextIsPreviewedInTheLookOfTheWelcome(): void
    {
        $this->logInAs('admin1');

        $this->client->request('GET', '/pages/edit');
        self::assertSelectorExists('[data-description-preview-target="body"].home-intro__text');
        $this->client->request('GET', '/pages/edit/Rules/');
        self::assertSelectorNotExists('.home-intro__text');
    }

    public function testAnOlderVersionIsComparedAndBroughtBack(): void
    {
        $this->save('/Rules/', "Be kind.\n\nBe fair.", 'referee1', 0);
        $this->save('/Rules/', "Be kind.\n\nBe <quick>.", 'admin1', 1);
        $this->logInAs('admin1');

        $crawler = $this->client->request('GET', '/pages/edit/Rules/');
        $links = $crawler->filter('details.text-edit__versions a');
        self::assertSame('Older versions (1)', trim($crawler->filter('details.text-edit__versions summary')->text()));
        self::assertSame(['/pages/edit/Rules/?version=1', '_blank', 'noopener'], [$links->attr('href'), $links->attr('target'), $links->attr('rel')]);
        self::assertStringContainsString('referee1', $crawler->filter('details.text-edit__versions li')->text());

        $crawler = $this->client->request('GET', '/pages/edit/Rules/?version=1');

        self::assertPageTitleSame('Older version of Rules · BZOWL');
        self::assertSame(['Pages', 'Rules', 'Edit', 'Older version'], $this->texts($crawler, 'nav.breadcrumb li'));
        self::assertStringContainsString('by referee1. Compare it with the current text.', $crawler->filter('.alert--info')->text());
        self::assertSame('Older version', trim($crawler->filter('label[for="static_page_edit_rawContent"]')->text()));
        self::assertSame("Be kind.\n\nBe fair.", $this->form($crawler)->form()['static_page_edit[rawContent]']->getValue());
        $current = $this->theBoxBeside($crawler);
        self::assertSame('Current text', $current->filter('h2')->text());
        self::assertSame(['Only in the older version', 'Only in the current text'], $this->texts($current, 'dt'));
        self::assertSame(['Be fair.', 'Be <quick>.'], $this->texts($current, 'dd'));
        self::assertSame("Be kind.\n\nBe <quick>.", $current->filter('textarea[readonly]')->text(normalizeWhitespace: false));
        self::assertCount(0, $crawler->filter('details.text-edit__versions'));
        self::assertStringContainsString('Bring this text back', $this->button($crawler));

        $this->client->submit($this->form($crawler)->form());

        self::assertResponseRedirects('/Rules/');
        self::assertSame("<p>Be kind.</p>\n<p>Be fair.</p>", static::getContainer()->get(StaticPagesService::class)->getContent('/Rules/'));
        self::assertSame(3, $this->countVersions());
    }

    public function testAnotherAdminsSaveWhileAnOlderVersionIsOpenIsAConflict(): void
    {
        $this->save('/Rules/', 'Be kind.', 'admin1', 0);
        $this->save('/Rules/', 'Be fair.', 'admin1', 1);
        $this->logInAs('admin1');
        $opened = $this->client->request('GET', '/pages/edit/Rules/?version=1');
        $this->save('/Rules/', 'Be quick.', 'referee1', 2);

        $crawler = $this->client->submit($this->form($opened)->form());

        self::assertResponseStatusCodeSame(409);
        self::assertSelectorTextSame('h1', 'Edit Rules');
        self::assertSame('Their text', $this->theBoxBeside($crawler)->filter('h2')->text());
        self::assertStringContainsString('Replace their text', $this->button($crawler));
        self::assertSame('Be kind.', $this->form($crawler)->form()['static_page_edit[rawContent]']->getValue());
    }

    public function testATextComesBackToAnEmptiedPage(): void
    {
        $this->save('/Rules/', 'Be kind.', 'admin1', 0);
        $this->save('/Rules/', '', 'admin1', 1);
        $this->logInAs('admin1');

        $crawler = $this->client->request('GET', '/pages/edit/Rules/?version=1');

        $current = $this->theBoxBeside($crawler);
        self::assertStringContainsString('The page has no text now.', $current->text());
        self::assertCount(0, $current->filter('dl, textarea'));
        self::assertStringNotContainsString('Compare it', $crawler->filter('.alert--info')->text());
    }

    public function testAnOlderVersionWithTheSameTextSaysSo(): void
    {
        $this->save('/Rules/', 'Be kind.', 'admin1', 0);
        $this->save('/Rules/', 'Be fair.', 'admin1', 1);
        $this->save('/Rules/', 'Be kind.', 'admin1', 2);
        $this->logInAs('admin1');

        $current = $this->theBoxBeside($this->client->request('GET', '/pages/edit/Rules/?version=1'));

        self::assertStringContainsString('Both texts are the same.', $current->text());
        self::assertCount(0, $current->filter('dl'));
    }

    public function testAVersionOfTheOldWebsiteIsOnlyRead(): void
    {
        $this->persistOldText('/Rules/', '<p>Be <b>kind</b>. <a href="/bans">Bans</a></p><script>alert(1)</script><img src=x onerror=alert(1)>');
        $this->save('/Rules/', 'Be fair.', 'admin1', 0);
        $this->logInAs('admin1');
        self::assertStringContainsString('old website', $this->client->request('GET', '/pages/edit/Rules/')->filter('details.text-edit__versions li')->text());

        $crawler = $this->client->request('GET', '/pages/edit/Rules/?version=1');

        self::assertSelectorTextSame('h1', 'Older version of Rules');
        self::assertStringContainsString('cannot be brought back. Copy what you need from it into the current text.', $crawler->filter('.alert--info')->text());
        self::assertStringStartsWith('Current text', trim($crawler->filter('label[for="static_page_edit_rawContent"]')->text()));
        self::assertSame('Be fair.', $this->form($crawler)->form()['static_page_edit[rawContent]']->getValue());
        self::assertStringContainsString('Save changes', $this->button($crawler));
        $old = $this->theBoxBeside($crawler);
        self::assertSame('Older version', $old->filter('h2')->text());
        self::assertSame('Be kind. Bans', $old->filter('[role="region"]')->text());
        self::assertSame('_blank', $old->filter('[role="region"] a')->attr('target'));
        self::assertCount(0, $old->filter('script, img, [onerror]'));
    }

    /** Written on the old website, replaced here, and changed in the database since. */
    public function testVersionsBesideACurrentTextThatIsAnOldOne(): void
    {
        $this->persistOldText('/Rules/', '<p>First.</p>');
        $this->save('/Rules/', 'Second.', 'admin1', 0);
        $this->entityManager->getConnection()->update('bzowl_static_pages', ['content' => '<p>Third.</p>'], ['page' => '/Rules/']);
        $this->entityManager->clear();
        $this->logInAs('admin1');

        $crawler = $this->client->request('GET', '/pages/edit/Rules/?version=1');
        self::assertSame('First.', $this->theBoxBeside($crawler)->filter('[role="region"]')->text());
        self::assertSame('Text', trim($crawler->filter('label[for="static_page_edit_rawContent"]')->text()));
        self::assertStringNotContainsString('Copy what you need', $crawler->filter('.alert--info')->text());

        $crawler = $this->client->request('GET', '/pages/edit/Rules/?version=2');
        self::assertSelectorTextSame('h1', 'Older version of Rules');
        self::assertSame('Third.', $this->theBoxBeside($crawler)->filter('[role="region"]')->text());
        self::assertSame('Older version', trim($crawler->filter('label[for="static_page_edit_rawContent"]')->text()));
        self::assertSame('Second.', $this->form($crawler)->form()['static_page_edit[rawContent]']->getValue());
        self::assertStringContainsString('Bring this text back', $this->button($crawler));

        $this->client->submit($this->form($crawler)->form());

        self::assertResponseRedirects('/Rules/');
        self::assertSame('<p>Second.</p>', static::getContainer()->get(StaticPagesService::class)->getContent('/Rules/'));
    }

    public function testAnOlderVersionOfTheHomeText(): void
    {
        $this->save('/', 'We play.', 'admin1', 0);
        $this->save('/', 'We play on.', 'admin1', 1);
        $this->logInAs('admin1');

        $crawler = $this->client->request('GET', '/pages/edit?version=1');

        self::assertSelectorTextSame('h1', 'Older version of the welcome text');
        self::assertSame(['Pages', 'Home', 'Edit welcome text', 'Older version'], $this->texts($crawler, 'nav.breadcrumb li'));
    }

    public function testAVersionThatDoesNotExistIsNotFound(): void
    {
        $this->save('/Rules/', 'Be kind.', 'admin1', 0);
        $this->logInAs('admin1');

        foreach (['7', 'x', ''] as $number) {
            $this->client->request('GET', '/pages/edit/Rules/?version=' . $number);
            self::assertResponseStatusCodeSame(404, $number);
        }
        self::assertCount(0, $this->client->request('GET', '/pages/edit/Rules/')->filter('details.text-edit__versions'));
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

    /** One only: a second would lie on top of it, with the same id. */
    private function theBoxBeside(Crawler $page): Crawler
    {
        self::assertCount(1, $page->filter('#beside-title'));
        $box = $page->filter('.text-edit > .text-edit__beside');
        self::assertCount(1, $box);

        return $box;
    }

    private function button(Crawler $page): string
    {
        return $page->filter('form[name="static_page_edit"] button[type="submit"]')->text();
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
