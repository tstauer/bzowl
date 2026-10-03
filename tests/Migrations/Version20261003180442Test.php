<?php

declare(strict_types=1);

namespace App\Tests\Migrations;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\Query\Query;
use DoctrineMigrations\Version20261003180442;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

require_once dirname(__DIR__, 2) . '/migrations/Version20261003180442.php';

/**
 * The migration that gives every match an entry time. Legacy matches never had
 * one, so they get the end of the match. The planned UPDATEs are plain SQL, so
 * these tests run them on an in-memory database and look at the rows. The final
 * ALTER TABLE is MySQL only, so they only check where it comes in the plan.
 */
final class Version20261003180442Test extends TestCase
{
    private const string NOT_NULL = 'ALTER TABLE bzowl_match MODIFY created_at DATETIME NOT NULL';

    public function testFillsAMissingEntryTimeWithTheEndOfTheMatch(): void
    {
        // Durations as Doctrine stores them; the second one is longer than an hour.
        $connection = $this->databaseWithMatches([
            ['id' => 1, 'timestamp' => '2026-07-15 17:00:00', 'duration' => '+P00Y00M00DT00H30M00S', 'created_at' => null],
            ['id' => 2, 'timestamp' => '2026-07-15 23:00:00', 'duration' => '+P00Y00M00DT01H15M00S', 'created_at' => null],
        ]);

        $this->runUp($connection);

        $this->assertSame('2026-07-15 17:30:00', $this->entryTime($connection, 1));
        $this->assertSame('2026-07-16 00:15:00', $this->entryTime($connection, 2));
    }

    public function testKeepsAnEntryTimeThatWasRecorded(): void
    {
        $connection = $this->databaseWithMatches([
            ['id' => 1, 'timestamp' => '2026-07-15 17:00:00', 'duration' => '+P00Y00M00DT00H30M00S', 'created_at' => '2026-07-16 09:12:00'],
        ]);

        $this->runUp($connection);

        $this->assertSame('2026-07-16 09:12:00', $this->entryTime($connection, 1));
    }

    public function testRequiresTheEntryTimeOnlyAfterFillingItIn(): void
    {
        $migration = $this->migrationOn($this->databaseWithMatches([
            ['id' => 1, 'timestamp' => '2026-07-15 17:00:00', 'duration' => '+P00Y00M00DT00H30M00S', 'created_at' => null],
        ]));

        $migration->up(new Schema());

        $statements = $this->statements($migration);
        $this->assertSame(self::NOT_NULL, end($statements));
        $this->assertCount(1, array_keys($statements, self::NOT_NULL, true));
    }

    public function testPlansTheSqlForAFreshDatabase(): void
    {
        // "migrate --write-sql" or "--dry-run" on an empty database: the match
        // table does not exist yet while this migration plans its SQL.
        $migration = $this->migrationOn(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]));

        $migration->up(new Schema());

        $this->assertSame([self::NOT_NULL], $this->statements($migration));
    }

    public function testGoingBackAllowsAnEmptyEntryTimeAgain(): void
    {
        $migration = $this->migrationOn($this->databaseWithMatches([]));

        $migration->down(new Schema());

        $this->assertSame(['ALTER TABLE bzowl_match MODIFY created_at DATETIME DEFAULT NULL'], $this->statements($migration));
    }

    /**
     * Plans the migration and runs every planned statement except the MySQL-only
     * ALTER TABLE, the way "migrate" would.
     */
    private function runUp(Connection $connection): void
    {
        $migration = $this->migrationOn($connection);
        $migration->up(new Schema());

        foreach ($migration->getSql() as $query) {
            if ($query->getStatement() !== self::NOT_NULL) {
                $connection->executeStatement($query->getStatement(), $query->getParameters(), $query->getTypes());
            }
        }
    }

    private function entryTime(Connection $connection, int $id): mixed
    {
        return $connection->fetchOne('SELECT created_at FROM bzowl_match WHERE id = ?', [$id]);
    }

    /**
     * @return list<string>
     */
    private function statements(Version20261003180442 $migration): array
    {
        return array_map(static fn(Query $query): string => $query->getStatement(), $migration->getSql());
    }

    private function migrationOn(Connection $connection): Version20261003180442
    {
        return new Version20261003180442($connection, new NullLogger());
    }

    /**
     * @param list<array{id: int, timestamp: string, duration: string, created_at: ?string}> $rows
     */
    private function databaseWithMatches(array $rows): Connection
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $connection->executeStatement('CREATE TABLE bzowl_match (id INTEGER PRIMARY KEY, timestamp DATETIME NOT NULL, duration VARCHAR(255) NOT NULL, created_at DATETIME NULL)');
        foreach ($rows as $row) {
            $connection->insert('bzowl_match', $row);
        }

        return $connection;
    }
}
