<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Entity\PathEntity;
use App\Entity\UserBanEntity;
use App\Entity\UserEntity;
use App\Enum\UserStatusEnum;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * app:migrate_v2 reads the tables of the old website. One account it cannot
 * take over would stop the whole migration.
 */
final class MigrateV2CommandTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private CommandTester $tester;

    protected function setUp(): void
    {
        $kernel = self::bootKernel();
        $this->entityManager = static::getContainer()->get('doctrine')->getManager();
        // The rollback on teardown removes the old tables, too.
        $this->entityManager->beginTransaction();
        $this->createOldTables();
        $this->tester = new CommandTester((new Application($kernel))->find('app:migrate_v2'));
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

    public function testTheOldPageBansIsNoStaticPage(): void
    {
        // The list of bans has its own route; /Bans/ leads there.
        $connection = $this->entityManager->getConnection();
        $connection->insert('cms_paths', ['request_path' => 'Rules/', 'title' => 'Rules', 'addon' => 'staticPageEditor']);
        $connection->insert('cms_paths', ['request_path' => 'Bans/', 'title' => 'Bans', 'addon' => 'newsSystem']);

        $this->tester->execute([]);

        $paths = $this->entityManager->getRepository(PathEntity::class)->findBy(['requestPath' => ['Rules/', 'Bans/']]);
        self::assertSame(['Rules/'], array_map(static fn(PathEntity $path): string => $path->getRequestPath(), $paths));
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
