<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\PathEntity;
use App\Entity\StaticPagesEntity;
use App\Repository\UserRepository;
use App\Service\StaticPagesService;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/** Admins add, rename, and delete the league's own pages (docs/domain/static-pages.md). */
final class StaticPageNamePageTest extends WebTestCase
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

    public function testAnAdminAddsAPageAndWritesItsText(): void
    {
        $this->logInAs('admin1');
        $crawler = $this->client->request('GET', '/pages/add');

        self::assertPageTitleSame('Add page · BZOWL');
        self::assertSame(['Pages', 'Add page'], $this->texts($crawler, 'nav.breadcrumb li'));
        self::assertSame(['Name', 'Address'], $this->texts($crawler, 'form[name="static_page_name"] label'));
        self::assertSame([
            'The heading of the page and its link in the footer.',
            'Letters from A to Z, digits, and hyphens. “Map-list” opens at /Map-list/.',
        ], $this->texts($crawler, '.form-help'));
        // The browser must not offer the admin's own name and address.
        self::assertSame('off', $crawler->filter('form[name="static_page_name"]')->attr('autocomplete'));
        self::assertSame('/pages', $crawler->filter('.form-actions a')->attr('href'));

        $this->submit($crawler, ['title' => ' Map list ', 'address' => ' /Map-list/ ']);

        self::assertResponseRedirects('/pages/edit/Map-list/');
        $this->client->followRedirect();
        self::assertSelectorTextSame('h1', 'Edit Map list');
        $this->client->request('GET', '/Map-list/');
        self::assertSelectorTextSame('h1', 'Map list');
    }

    #[TestWith(['', 'Map-list', 'A page needs a name.'])]
    #[TestWith(['Map list', '', 'A page needs an address.'])]
    #[TestWith(['Map list', ' / ', 'A page needs an address.'])]
    #[TestWith(['Map list', 'Map list', 'Use only letters from A to Z, digits, and hyphens, such as “Map-list”.'])]
    #[TestWith(['Map list', 'Kartenübersicht', 'Use only letters from A to Z, digits, and hyphens, such as “Map-list”.'])]
    #[TestWith(['Map list', 'maps/new', 'Use only letters from A to Z, digits, and hyphens, such as “Map-list”.'])]
    #[TestWith(['Map list', '-maps', 'Use only letters from A to Z, digits, and hyphens, such as “Map-list”.'])]
    public function testANameAndAnAddressAreChecked(string $title, string $address, string $error): void
    {
        $this->logInAs('admin1');

        $crawler = $this->submit($this->client->request('GET', '/pages/add'), ['title' => $title, 'address' => $address]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([$error], $this->texts($crawler, '.form-error'));
        self::assertSame('1 problem needs your attention', trim($crawler->filter('.alert--error .alert__title')->text()));
        self::assertSame(0, $this->countPages());
    }

    public function testANameAndAnAddressHaveAtMost100Characters(): void
    {
        $this->logInAs('admin1');

        $crawler = $this->submit($this->client->request('GET', '/pages/add'), ['title' => str_repeat('n', 101), 'address' => str_repeat('a', 101)]);

        self::assertSame([
            'A page name can have at most 100 characters (this one has 101).',
            'An address can have at most 100 characters (this one has 101).',
        ], $this->texts($crawler, '.form-error'));

        $this->submit($crawler, ['title' => str_repeat('n', 100), 'address' => str_repeat('a', 100)]);

        self::assertResponseRedirects('/pages/edit/' . str_repeat('a', 100) . '/');
    }

    /** A page there would hide a part of the website, or never show. */
    #[TestWith(['News'])]
    #[TestWith(['teams'])]
    #[TestWith(['Servers'])]
    #[TestWith(['Bans'])]
    #[TestWith(['pages'])]
    #[TestWith(['API'])]
    #[TestWith(['Assets'])]
    #[TestWith(['build'])]
    #[TestWith(['pm'])]
    #[TestWith(['Online'])]
    #[TestWith(['rules'])]
    #[TestWith(['FAQ'])]
    #[TestWith(['WINTER-CUP'])]
    #[TestWith(['chat'])]
    public function testAnAddressThatIsTakenIsRefused(string $address): void
    {
        $this->persistPath('/Winter-cup/', 'Winter cup');
        $this->persistPath('/Chat/', 'Chat', 'chatSystem');
        $this->persistPath('/Map-list/', 'Map list');
        $this->logInAs('admin1');
        $error = sprintf('“%s” is already an address of this website. Choose another one.', $address);

        $crawler = $this->submit($this->client->request('GET', '/pages/add'), ['title' => 'A page', 'address' => $address]);
        self::assertSame([$error], $this->texts($crawler, '.form-error'));

        $crawler = $this->submit($this->client->request('GET', '/pages/rename/Map-list/'), ['title' => 'A page', 'address' => $address]);
        self::assertSame([$error], $this->texts($crawler, '.form-error'));
        self::assertSame(3, $this->countPages());
    }

    /** Left by a save in the same moment as a delete. A new page brings it to light; an old one would mix with it. */
    #[TestWith([true])]
    #[TestWith([false])]
    public function testALeftoverTextIsForANewPageOnly(bool $asVersion): void
    {
        $this->persistPath('/Map-list/', 'Map list');
        if ($asVersion) {
            $this->write('/Maps/', 'A leftover.');
            $this->entityManager->getConnection()->delete('bzowl_static_pages', ['page' => '/Maps/']);
        } else {
            $this->persistOldText('/Maps/');
        }
        $this->entityManager->clear();
        $this->logInAs('admin1');

        $crawler = $this->submit($this->client->request('GET', '/pages/rename/Map-list/'), ['title' => 'Maps', 'address' => 'maps']);
        self::assertSame(['“maps” is already an address of this website. Choose another one.'], $this->texts($crawler, '.form-error'));

        $this->submit($this->client->request('GET', '/pages/add'), ['title' => 'Maps', 'address' => 'maps']);
        self::assertResponseRedirects('/pages/edit/maps/');
    }

    public function testAnAdminRenamesAPageAndItsAddress(): void
    {
        $this->persistPath('/Map-list/', 'Map list');
        $this->write('/Map-list/', 'Two maps.');
        $this->logInAs('admin1');
        $crawler = $this->client->request('GET', '/pages/rename/map-list');

        self::assertPageTitleSame('Rename Map list · BZOWL');
        self::assertSame(['Pages', 'Map list', 'Rename'], $this->texts($crawler, 'nav.breadcrumb li'));
        $form = $crawler->filter('form[name="static_page_name"]')->form();
        self::assertSame(['Map list', 'Map-list'], [$form['static_page_name[title]']->getValue(), $form['static_page_name[address]']->getValue()]);
        self::assertStringEndsWith('If you change it, links to /Map-list/ stop working.', $this->texts($crawler, '.form-help')[1]);

        $this->submit($crawler, ['title' => 'Our maps', 'address' => 'Maps']);

        self::assertResponseRedirects('/pages');
        $this->entityManager->clear();
        $crawler = $this->client->request('GET', '/Maps/');
        self::assertSelectorTextSame('h1', 'Our maps');
        self::assertSame('Two maps.', $crawler->filter('.league-text')->text());
        $this->client->request('GET', '/Map-list/');
        self::assertResponseStatusCodeSame(404);
    }

    /** An address of the old website may have characters a new one may not. */
    public function testAnUnchangedAddressIsNotChecked(): void
    {
        $this->persistPath('/Map list/', 'Map list');
        $this->logInAs('admin1');

        $this->submit($this->client->request('GET', '/pages/rename/Map%20list/'), ['title' => 'Our maps']);

        self::assertResponseRedirects('/pages');
        self::assertSame(['/Map list/', 'Our maps'], $this->entityManager->getConnection()->fetchNumeric('SELECT request_path, title FROM bzowl_cms_paths'));
    }

    /** /Servers/ of the old website shows; /servers/ is the server list. */
    public function testAnAddressCanChangeItsCaseUnlessThatHidesThePage(): void
    {
        $this->persistPath('/map-list/', 'Map list');
        $this->write('/map-list/', 'Two maps.');
        $this->persistPath('/Servers/', 'Our servers');
        $this->logInAs('admin1');

        $this->submit($this->client->request('GET', '/pages/rename/map-list/'), ['address' => 'Map-List']);
        self::assertResponseRedirects('/pages');

        $crawler = $this->submit($this->client->request('GET', '/pages/rename/Servers/'), ['address' => 'servers']);
        self::assertSame(['“servers” is already an address of this website. Choose another one.'], $this->texts($crawler, '.form-error'));
    }

    public function testRulesKeepTheirAddress(): void
    {
        $this->logInAs('admin1');
        $crawler = $this->client->request('GET', '/pages/rename/Rules/');

        self::assertSame(['Name'], $this->texts($crawler, 'form[name="static_page_name"] label'));
        self::assertSame(['The heading of the page and its link in the footer. The address stays /Rules/.'], $this->texts($crawler, '.form-help'));
        $this->submit($crawler, ['title' => 'League rules']);

        self::assertResponseRedirects('/pages');
        $this->entityManager->clear();
        $this->client->request('GET', '/Rules/');
        self::assertSelectorTextSame('h1', 'League rules');
    }

    public function testAnAdminDeletesAPageAfterBeingAsked(): void
    {
        $this->persistPath('/Winter-cup/', 'Winter cup');
        $this->write('/Winter-cup/', 'Eight teams.');
        $this->logInAs('admin1');
        $crawler = $this->client->request('GET', '/pages/delete/Winter-cup/');

        self::assertPageTitleSame('Delete Winter cup? · BZOWL');
        self::assertSame(['Pages', 'Winter cup', 'Delete'], $this->texts($crawler, 'nav.breadcrumb li'));
        self::assertSame([
            'The page, its text, and all older versions are deleted.',
            'Links to /Winter-cup/ stop working.',
            'This cannot be undone.',
        ], $this->texts($crawler, '.confirm__list li'));
        self::assertStringContainsString('Only hide it from visitors? Empty its text instead', $crawler->filter('.confirm')->text());
        self::assertSame('/pages', $crawler->filter('.form-actions a')->attr('href'));

        $this->client->submit($crawler->filter('.confirm form')->form());

        self::assertResponseRedirects('/pages');
        $this->entityManager->clear();
        self::assertSame(0, $this->countPages());
        self::assertSame(0, $this->entityManager->getConnection()->fetchOne('SELECT COUNT(*) FROM bzowl_static_page_version'));
        $this->client->request('GET', '/Winter-cup/');
        self::assertResponseStatusCodeSame(404);
    }

    /** An empty page is hidden already, and an old text cannot be saved empty. */
    #[TestWith([true])]
    #[TestWith([false])]
    public function testNoTipToEmptyATextThatCannotBeEmptied(bool $hasOldText): void
    {
        $this->persistPath('/Contact/', 'Contact');
        if ($hasOldText) {
            $this->persistOldText('/Contact/');
        }
        $this->logInAs('admin1');

        $crawler = $this->client->request('GET', '/pages/delete/Contact/');

        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('Empty its text', $crawler->filter('.confirm')->text());
    }

    #[TestWith(['/pages/rename/'])]
    #[TestWith(['/pages/rename/Nowhere/'])]
    #[TestWith(['/pages/delete/'])]
    #[TestWith(['/pages/delete/Rules/'])]
    #[TestWith(['/pages/delete/faq'])]
    #[TestWith(['/pages/delete/Nowhere/'])]
    public function testWhatCannotBeRenamedOrDeletedIsNotFound(string $url): void
    {
        $this->logInAs('admin1');

        foreach (['GET', 'POST'] as $method) {
            $this->client->request($method, $url);
            self::assertResponseStatusCodeSame(404, $method);
        }
    }

    #[TestWith(['player1'])]
    #[TestWith(['referee1'])]
    #[TestWith([null])]
    public function testNobodyElseMay(?string $persona): void
    {
        $this->persistPath('/Map-list/', 'Map list');
        if ($persona !== null) {
            $this->logInAs($persona);
        }

        foreach (['/pages/add', '/pages/rename/Map-list/', '/pages/delete/Map-list/'] as $url) {
            foreach (['GET', 'POST'] as $method) {
                $this->client->request($method, $url, ['static_page_name' => ['title' => 'Mine', 'address' => 'Mine']]);
                if ($persona !== null) {
                    self::assertResponseStatusCodeSame(403, $method . ' ' . $url);
                } else {
                    self::assertStringStartsWith('https://my.bzflag.org/weblogin.php', (string) $this->client->getResponse()->headers->get('Location'), $method . ' ' . $url);
                }
            }
        }
        self::assertSame(['/Map-list/', 'Map list'], $this->entityManager->getConnection()->fetchNumeric('SELECT request_path, title FROM bzowl_cms_paths'));
        self::assertSame(1, $this->countPages());
    }

    public function testADeleteWithoutItsTokenDeletesNothing(): void
    {
        $this->persistPath('/Map-list/', 'Map list');
        $this->logInAs('admin1');

        $this->client->request('POST', '/pages/delete/Map-list/', ['form' => ['_token' => 'wrong'], 'static_page_delete' => ['_token' => 'wrong']]);

        self::assertSame(1, $this->countPages());
    }

    /** @param array<string, string> $values */
    private function submit(Crawler $page, array $values): Crawler
    {
        $form = $page->filter('form[name="static_page_name"]')->form();
        foreach ($values as $field => $value) {
            $form["static_page_name[$field]"] = $value;
        }

        return $this->client->submit($form);
    }

    /** @return list<string> */
    private function texts(Crawler $crawler, string $selector): array
    {
        return $crawler->filter($selector)->each(static fn(Crawler $node): string => trim($node->text()));
    }

    private function countPages(): int
    {
        return (int) $this->entityManager->getConnection()->fetchOne('SELECT COUNT(*) FROM bzowl_cms_paths');
    }

    private function write(string $address, string $markdown): void
    {
        $admin = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => 'admin1']);
        static::getContainer()->get(StaticPagesService::class)->save($address, $markdown, $admin, 0);
    }

    private function persistPath(string $address, string $title, string $addon = 'staticPageEditor'): void
    {
        $this->entityManager->persist((new PathEntity())->setRequestPath($address)->setTitle($title)->setAddon($addon));
        $this->entityManager->flush();
    }

    private function persistOldText(string $address): void
    {
        $page = new StaticPagesEntity();
        $page->setPage($address);
        $page->setContent('<p>Old.</p>');
        $page->setLastModified(new DateTimeImmutable('2014-03-03 12:00:00 UTC'));
        $this->entityManager->persist($page);
        $this->entityManager->flush();
    }

    private function logInAs(string $username): void
    {
        $this->client->request('GET', '/login/test/' . $username);
    }
}
