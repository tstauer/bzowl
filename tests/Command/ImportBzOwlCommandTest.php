<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Entity\NewsEntity;
use App\Entity\PathEntity;
use App\Entity\UserBanEntity;
use App\Entity\UserEntity;
use App\Enum\UserStatusEnum;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * app:import:bz-owl reads the tables of the old website. One account it cannot
 * take over would stop the whole migration.
 */
final class ImportBzOwlCommandTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;
    private CommandTester $tester;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        // The rollback on teardown removes the old tables, too.
        $this->entityManager->beginTransaction();
        $this->createOldTables();
        $this->tester = new CommandTester((new Application(static::$kernel))->find('app:import:bz-owl'));
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
    }

    #[TestWith(['active', UserStatusEnum::ACTIVE])]
    #[TestWith(['deleted', UserStatusEnum::DELETED])]
    #[TestWith(['login disabled', UserStatusEnum::LOGIN_DISABLED])]
    public function testTakesOverTheStatusOfAnAccount(string $oldStatus, UserStatusEnum $expected): void
    {
        $name = 'migrated-' . bin2hex(random_bytes(4));
        $this->entityManager->getConnection()->insert('users', [
            'external_id' => $name,
            'name' => $name,
            'status' => $oldStatus,
        ]);

        $this->tester->execute([]);

        $this->tester->assertCommandIsSuccessful();
        $user = $this->entityManager->getRepository(UserEntity::class)->findOneBy(['username' => $name]);
        self::assertSame($expected, $user?->status);
    }

    public function testABannedAccountBecomesActiveWithABanWithoutAnEnd(): void
    {
        $this->entityManager->getConnection()->insert('users', ['external_id' => 'b1', 'name' => 'old-banned', 'status' => 'banned']);

        $this->tester->execute([]);

        $this->tester->assertCommandIsSuccessful();
        $user = $this->entityManager->getRepository(UserEntity::class)->findOneBy(['username' => 'old-banned']);
        self::assertSame(UserStatusEnum::ACTIVE, $user?->status);
        $bans = $this->entityManager->getRepository(UserBanEntity::class)->findBy(['user' => $user]);
        self::assertCount(1, $bans);
        self::assertSame('Banned on the old website.', $bans[0]->reason);
        self::assertNull($bans[0]->endsAt);
        self::assertNull($bans[0]->createdAt);
        self::assertNull($bans[0]->createdBy);
    }

    public function testAMigratedPageOpensAtItsOldAddress(): void
    {
        // The old website stored its paths without the slash in front.
        $this->insertOldPage('Rules/', 'Rules', '<p>Be kind.</p>');

        $this->tester->execute([]);
        $this->client->request('GET', '/Rules/');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Rules');
        self::assertSelectorTextSame('main .user-content', 'Be kind.');
    }

    public function testTheNewHomePageShowsTheOldHomeText(): void
    {
        $this->insertOldPage('/', 'Home', '<p>Old welcome.</p>');

        $this->tester->execute([]);
        $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Welcome to BZOWL');
        self::assertSelectorTextSame('.home-intro__text', 'Old welcome.');
        self::assertSelectorExists('.news-strip');
    }

    #[TestWith(['PM/', 'pmSystem'])]
    #[TestWith(['News/', 'newsSystem'])]
    #[TestWith(['Bans/', 'newsSystem'])]
    #[TestWith(['Config/', 'configSystem'])]
    #[TestWith(['Teams/', 'teamSystem'])]
    #[TestWith(['Pages/', 'pageSystem'])]
    #[TestWith(['Logout/', 'logoutSystem'])]
    #[TestWith(['Online/', 'onlineUserSystem'])]
    #[TestWith(['Matches/', 'matchServices'])]
    public function testAnOldPageOfAnotherAddOnDoesNotBecomeAnEmptyPage(string $path, string $addon): void
    {
        $this->entityManager->getConnection()->insert('cms_paths', ['request_path' => $path, 'title' => 'Old', 'addon' => $addon]);

        $this->tester->execute([]);

        $this->tester->assertCommandIsSuccessful();
        $paths = $this->entityManager->getRepository(PathEntity::class)->findBy(['requestPath' => [$path, '/' . $path]]);
        self::assertSame([], $paths);
    }

    /** The old website stored the path as the visitor typed it, the table's default is "news". */
    #[TestWith(['News/'])]
    #[TestWith(['news/'])]
    #[TestWith(['news'])]
    public function testAnOldNewsEntryIsInTheNews(string $oldPage): void
    {
        $this->insertOldNews($oldPage, 'Season opens');

        $this->tester->execute([]);

        $this->tester->assertCommandIsSuccessful();
        self::assertContains('Season opens', $this->titlesOn('/news'));
        self::assertStringContainsString('Season opens', $this->client->request('GET', '/')->filter('main')->text());
        self::assertNotContains('Season opens', $this->titlesOn('/bans'));
    }

    #[TestWith(['Bans/'])]
    #[TestWith(['bans/'])]
    public function testAnOldBanAnnouncementIsInTheListOfBansOnly(string $oldPage): void
    {
        $this->insertOldNews($oldPage, 'Somebody is banned');

        $this->tester->execute([]);

        $this->tester->assertCommandIsSuccessful();
        self::assertContains('Somebody is banned', $this->titlesOn('/bans'));
        self::assertNotContains('Somebody is banned', $this->titlesOn('/news'));
        $entry = $this->entityManager->getRepository(NewsEntity::class)->findOneBy(['title' => 'Somebody is banned']);
        $this->client->request('GET', '/news/' . $entry?->id);
        self::assertResponseStatusCodeSame(404);
    }

    public function testStopsAtAStatusItDoesNotKnowAndNamesTheAccount(): void
    {
        $this->entityManager->getConnection()->insert('users', [
            'external_id' => 'odd',
            'name' => 'odd-status',
            'status' => 'active,banned',
        ]);

        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage('"odd-status"');

        $this->tester->execute([]);
    }

    private function insertOldPage(string $path, string $title, string $html): void
    {
        $connection = $this->entityManager->getConnection();
        $connection->insert('cms_paths', ['request_path' => $path, 'title' => $title, 'addon' => 'staticPageEditor']);
        $connection->insert('static_pages', [
            'author' => 1,
            'page' => $path,
            'content' => $html,
            'raw_content' => $html,
            'last_modified' => '2013-01-01 12:00:00',
        ]);
    }

    private function insertOldNews(string $page, string $title): void
    {
        // Only this entry, so it is on the first page of its list.
        $this->entityManager->createQuery('DELETE FROM ' . NewsEntity::class)->execute();
        $this->entityManager->createQuery('DELETE FROM ' . UserBanEntity::class)->execute();
        $this->entityManager->getConnection()->insert('newssystem', [
            'title' => $title,
            'timestamp' => '2013-01-01 12:00:00',
            'author' => 'old-admin',
            'msg' => '<p>Old text.</p>',
            'raw_msg' => 'Old text.',
            'page' => $page,
        ]);
    }

    /** @return list<string> */
    private function titlesOn(string $address): array
    {
        $crawler = $this->client->request('GET', $address);
        self::assertResponseIsSuccessful();

        return $crawler->filter('.news-entry__title')->each(static fn ($title): string => trim($title->text()));
    }

    /** The columns the command reads, as in bz-owl.sql. */
    private function createOldTables(): void
    {
        $connection = $this->entityManager->getConnection();
        foreach ([
            'users (id INTEGER PRIMARY KEY, external_id TEXT, name TEXT, status TEXT)',
            'static_pages (id INTEGER PRIMARY KEY, author INTEGER, page TEXT, content TEXT, raw_content TEXT, last_modified TEXT)',
            'cms_paths (id INTEGER PRIMARY KEY, request_path TEXT, title TEXT, addon TEXT)',
            'newssystem (id INTEGER PRIMARY KEY, title TEXT, timestamp TEXT, author TEXT, msg TEXT, raw_msg TEXT, page TEXT)',
        ] as $table) {
            $connection->executeStatement('CREATE TABLE ' . $table);
        }
    }
}
