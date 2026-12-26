<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Entity\NewsEntity;
use App\Entity\UserEntity;
use App\Enum\UserStatusEnum;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Console\Command\Command;

final class ImportBzionCommandTest extends ImportCommandTestCase
{
    protected function commandName(): string
    {
        return 'app:import:bzion';
    }

    protected function oldTables(): array
    {
        return [
            'CREATE TABLE migration_log (version INTEGER, migration_name TEXT)',
            "INSERT INTO migration_log VALUES (20180114092648, 'LastOfTheRelease')",
            'CREATE TABLE countries (id INTEGER PRIMARY KEY, iso TEXT)',
            "INSERT INTO countries VALUES (1, 'XX'), (2, 'DE'), (3, 'AN')",
            "CREATE TABLE players (id INTEGER PRIMARY KEY, bzid TEXT DEFAULT '', team INTEGER, username TEXT, status TEXT DEFAULT 'active',
                outdated INTEGER DEFAULT 0, description TEXT, country INTEGER DEFAULT 1, timezone TEXT DEFAULT 'UTC',
                joined TEXT DEFAULT '2015-01-01 00:00:00', last_login TEXT, admin_notes TEXT)",
            "CREATE TABLE news (id INTEGER PRIMARY KEY, subject TEXT, content TEXT, created TEXT DEFAULT '2016-01-01 00:00:00', author INTEGER, status TEXT DEFAULT 'published')",
        ];
    }

    public function testAPlayerComesOver(): void
    {
        $this->player(7, 'Anna', [
            'bzid' => '4711', 'country' => 2, 'timezone' => 'Europe/Berlin', 'description' => 'Tanks & tea',
            'joined' => '2014-05-06 07:08:09', 'last_login' => '2017-01-02 03:04:05', 'admin_notes' => 'Nice',
        ]);

        $this->import();

        $player = $this->entityManager->find(UserEntity::class, 7);
        self::assertNotNull($player, 'the old number stays, so old links can lead here');
        self::assertSame(['Anna', '4711', 'DE', 'Europe/Berlin', 'Tanks & tea', 'Nice'], [
            $player->username, $player->bzbbId, $player->country, $player->timezone, $player->description, $player->adminComments,
        ]);
        self::assertSame(UserStatusEnum::ACTIVE, $player->status);
        self::assertSame('2014-05-06T07:08:09+00:00', $player->createdAt?->format('c'));
        self::assertSame('2017-01-02T03:04:05+00:00', $player->lastLoginAt?->format('c'));
        self::assertStringContainsString('Players 1 1 0', $this->screen());
    }

    #[TestWith(['active', UserStatusEnum::ACTIVE])]
    #[TestWith(['reported', UserStatusEnum::ACTIVE])]
    #[TestWith(['banned', UserStatusEnum::ACTIVE])]
    #[TestWith(['disabled', UserStatusEnum::LOGIN_DISABLED])]
    #[TestWith(['test', UserStatusEnum::LOGIN_DISABLED])]
    #[TestWith(['deleted', UserStatusEnum::DELETED])]
    public function testTheStatusOfAnAccount(string $old, UserStatusEnum $expected): void
    {
        $this->player(7, 'Anna', ['status' => $old, 'description' => 'About me']);

        $this->import();

        $player = $this->entityManager->find(UserEntity::class, 7);
        self::assertSame($expected, $player?->status);
        // Nobody could read it on the old website any more.
        self::assertSame($expected === UserStatusEnum::ACTIVE ? 'About me' : '', $player->description);
    }

    /** "Unknown", and countries that do not exist any more. */
    #[TestWith([1])]
    #[TestWith([3])]
    public function testACountryWithoutACodeOfTodayIsLeftEmpty(int $country): void
    {
        $this->player(7, 'Anna', ['country' => $country]);

        $this->import();

        self::assertNull($this->entityManager->find(UserEntity::class, 7)?->country);
    }

    public function testAnEmptyDateDoesNotStopTheImport(): void
    {
        $this->player(7, 'Anna', ['joined' => '0000-00-00 00:00:00', 'last_login' => '0000-00-00 00:00:00', 'timezone' => 'Moon/Base']);

        $this->import();

        $player = $this->entityManager->find(UserEntity::class, 7);
        self::assertNull($player?->lastLoginAt);
        self::assertNull($player->timezone);
        self::assertSame(date('Y'), $player->createdAt?->format('Y'), 'unknown, so the day of the import');
    }

    public function testNewsComeOverWithTheirAuthor(): void
    {
        $this->player(7, 'Anna');
        $this->news(3, 'Season starts', '**Soon**', ['author' => 7]);
        $this->news(4, 'Old link only', 'Text', ['status' => 'revision']);
        $this->news(5, 'Not finished', 'Text', ['status' => 'draft']);

        $this->import();

        $entry = $this->entityManager->find(NewsEntity::class, 3);
        self::assertSame(['Season starts', '<p><strong>Soon</strong></p>', '**Soon**', 'Anna'], [
            $entry?->title, trim((string) $entry?->content), $entry->rawContent, $entry->getAuthorName(),
        ]);
        self::assertSame('2016-01-01T00:00:00+00:00', $entry->createdAt?->format('c'));
        self::assertNotNull($this->entityManager->find(NewsEntity::class, 4));
        self::assertNull($this->entityManager->find(NewsEntity::class, 5));
        self::assertStringContainsString('News 3 2 1', $this->screen());
        self::assertStringContainsString('Old link only', $this->report());
    }

    public function testAFailureInTheNewsLeavesNoPlayerBehind(): void
    {
        $this->player(7, 'Anna');
        $this->news(3, 'A secret subject', 'A secret text', ['created' => 'not a date']);

        self::assertSame(Command::FAILURE, $this->runImport());

        $this->assertNothingStored();
        self::assertStringContainsString('News', $this->screen());
        self::assertStringContainsString('old number 3', $this->screen());
        self::assertStringNotContainsString('secret', $this->report());
    }

    public function testWithoutAYesNothingIsWritten(): void
    {
        $this->player(7, 'Anna');

        self::assertSame(Command::SUCCESS, $this->runImport(write: false));

        $this->assertNothingStored();
        self::assertStringContainsString('Players 1 1 0', $this->screen());
        self::assertStringContainsString('Nothing was written', $this->screen());
    }

    public function testASecondImportStops(): void
    {
        $this->player(7, 'Anna');
        $this->import();

        self::assertSame(Command::FAILURE, $this->runImport());

        self::assertStringContainsString('is not empty', $this->screen());
        self::assertSame([1], $this->stored('SELECT COUNT(*) FROM bzowl_user'));
    }

    public function testAnUnknownStatusStopsBeforeAnythingIsWritten(): void
    {
        $this->player(7, 'Anna', ['status' => 'active,banned']);

        self::assertSame(Command::FAILURE, $this->runImport());

        self::assertStringContainsString('players.status is "active,banned" in 1 row', $this->screen());
        $this->assertNothingStored();
    }

    public function testStopsAtTheLaterSchemaAndNamesIt(): void
    {
        $this->old->executeStatement('ALTER TABLE players DROP COLUMN status');
        $this->old->executeStatement("INSERT INTO migration_log VALUES (20180214080518, 'StatusBecomesFlags')");

        self::assertSame(Command::FAILURE, $this->runImport());

        self::assertStringContainsString('players.status', $this->screen());
        self::assertStringContainsString('20180214080518', $this->screen());
    }

    public function testTheSecondOfTwoNamesThatDifferOnlyInCaseGetsItsOldNumber(): void
    {
        $this->player(7, 'Løkke', ['bzid' => '1', 'last_login' => '2015-01-01 00:00:00']);
        $this->player(8, 'LOKKE', ['bzid' => '2', 'last_login' => '2017-01-01 00:00:00']);
        $this->player(9, 'lokke', ['bzid' => '3', 'last_login' => '2018-01-01 00:00:00', 'outdated' => 1]);

        $this->import();

        self::assertSame(['Løkke_7', 'LOKKE', 'lokke_9'], $this->stored('SELECT username FROM bzowl_user ORDER BY id'));
        self::assertStringContainsString('lokke → lokke_9', $this->report());
    }

    /** Nobody can log in with it, so it must not hold a name somebody could bring from the forum. */
    public function testAnAccountWithoutAForumNumberNeverKeepsItsName(): void
    {
        $this->player(7, 'Anna', ['bzid' => '']);

        $this->import();

        self::assertSame(['Anna_7'], $this->stored('SELECT username FROM bzowl_user'));
        self::assertSame([null], $this->stored('SELECT external_id FROM bzowl_user'));
    }

    /** The console writes the whole command line into the log when a command fails. */
    #[TestWith(['mysql://reader:s3cret@localhost/old'])]
    #[TestWith(['mysql://reader@localhost/old?password=s3cret'])]
    public function testRefusesADatabaseAddressWithAPassword(string $address): void
    {
        $this->tester->setInputs(['', 'yes']);

        self::assertSame(Command::FAILURE, $this->tester->execute([...$this->arguments(), 'database-url' => $address]));

        self::assertStringContainsString('without the password', $this->screen());
        self::assertStringNotContainsString('s3cret', $this->screen());
    }

    public function testADatabaseThatCannotBeReachedIsNamedWithoutItsAddress(): void
    {
        self::assertSame(Command::FAILURE, $this->tester->execute(
            [...$this->arguments(), 'database-url' => 'mysql://reader@127.0.0.1:1/old'],
            ['interactive' => false],
        ));

        self::assertStringContainsString('The old database cannot be read', $this->screen());
    }

    /** @param array<string, mixed> $values */
    private function player(int $id, string $name, array $values = []): void
    {
        $this->old->insert('players', ['id' => $id, 'username' => $name, 'bzid' => (string) (1000 + $id), ...$values]);
    }

    /** @param array<string, mixed> $values */
    private function news(int $id, string $subject, string $content, array $values = []): void
    {
        $this->old->insert('news', ['id' => $id, 'subject' => $subject, 'content' => $content, ...$values]);
    }
}
