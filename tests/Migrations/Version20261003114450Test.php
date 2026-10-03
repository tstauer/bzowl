<?php

declare(strict_types=1);

namespace App\Tests\Migrations;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\Exception\AbortMigration;
use Doctrine\Migrations\Query\Query;
use DoctrineMigrations\Version20261003114450;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

require_once dirname(__DIR__, 2) . '/migrations/Version20261003114450.php';

/**
 * The migration that records who entered each match. It runs against MySQL,
 * so these tests only look at the checks it makes and the SQL it plans,
 * using an in-memory database for the existing rows.
 */
final class Version20261003114450Test extends TestCase
{
    public function testPlansTheSqlForAFreshDatabase(): void
    {
        // "migrate --write-sql" or "--dry-run" on an empty database: the match
        // table does not exist yet while this migration plans its SQL.
        $migration = $this->migrationOn($this->emptyDatabase());

        $migration->up(new Schema());

        $this->assertNotEmpty($migration->getSql());
    }

    public function testStopsBeforeAnyChangeWhenAMatchHasNoUser(): void
    {
        $connection = $this->databaseWithMatches([['last_modified_by' => null, 'last_modified_at' => null]]);

        $this->expectException(AbortMigration::class);
        $this->expectExceptionMessage('1 matches have no user');

        $this->migrationOn($connection)->up(new Schema());
    }

    public function testExistingMatchesTakeTheirLastChangeAsTheEntry(): void
    {
        // Legacy rows have no time, so they stay without one. Matches entered in
        // the new app keep the time of their last change.
        $migration = $this->migrationOn($this->databaseWithMatches([['last_modified_by' => 1, 'last_modified_at' => null]]));

        $migration->up(new Schema());

        $this->assertContains(
            'UPDATE bzowl_match SET created_by = last_modified_by, created_at = last_modified_at',
            array_map(static fn(Query $query): string => $query->getStatement(), $migration->getSql()),
        );
    }

    public function testExistingMatchesStartAsNeverModified(): void
    {
        // Their last change became their entry, so "last modified" starts empty,
        // and only after the entry has been copied.
        $migration = $this->migrationOn($this->databaseWithMatches([['last_modified_by' => 1, 'last_modified_at' => '2026-09-20 18:00:00']]));

        $migration->up(new Schema());

        $statements = array_map(static fn(Query $query): string => $query->getStatement(), $migration->getSql());
        $copy = array_search('UPDATE bzowl_match SET created_by = last_modified_by, created_at = last_modified_at', $statements, true);
        $clear = array_search('UPDATE bzowl_match SET last_modified_by = NULL, last_modified_at = NULL', $statements, true);
        $this->assertIsInt($copy);
        $this->assertIsInt($clear);
        $this->assertGreaterThan($copy, $clear);
    }

    private function migrationOn(Connection $connection): Version20261003114450
    {
        return new Version20261003114450($connection, new NullLogger());
    }

    private function emptyDatabase(): Connection
    {
        return DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
    }

    /**
     * @param list<array{last_modified_by: ?int, last_modified_at: ?string}> $rows
     */
    private function databaseWithMatches(array $rows): Connection
    {
        $connection = $this->emptyDatabase();
        $connection->executeStatement('CREATE TABLE bzowl_match (id INTEGER PRIMARY KEY, last_modified_by INT NULL, last_modified_at DATETIME NULL)');
        foreach ($rows as $row) {
            $connection->insert('bzowl_match', $row);
        }

        return $connection;
    }
}
