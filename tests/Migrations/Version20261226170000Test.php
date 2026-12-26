<?php

declare(strict_types=1);

namespace App\Tests\Migrations;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\Exception\AbortMigration;
use Doctrine\Migrations\Query\Query;
use DoctrineMigrations\Version20261226170000;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

require_once dirname(__DIR__, 2) . '/migrations/Version20261226170000.php';

/**
 * The migration that allows a match result without a team. The way back must
 * never lose such a result, so it stops while there is one.
 */
final class Version20261226170000Test extends TestCase
{
    public function testAllowsAResultWithoutATeam(): void
    {
        $migration = $this->migrationOn($this->databaseWithTeams([]));

        $migration->up(new Schema());

        self::assertSame(['ALTER TABLE bzowl_match_result MODIFY team_id INT DEFAULT NULL'], $this->statements($migration));
    }

    public function testGoingBackRequiresATeamAgain(): void
    {
        $migration = $this->migrationOn($this->databaseWithTeams([1, 2]));

        $migration->down(new Schema());

        self::assertSame(['ALTER TABLE bzowl_match_result MODIFY team_id INT NOT NULL'], $this->statements($migration));
    }

    public function testGoingBackStopsWhileAResultHasNoTeam(): void
    {
        $migration = $this->migrationOn($this->databaseWithTeams([1, null, null]));

        $this->expectException(AbortMigration::class);
        $this->expectExceptionMessage('2 match results have no team.');

        $migration->down(new Schema());
    }

    /** @return list<string> */
    private function statements(Version20261226170000 $migration): array
    {
        return array_map(static fn(Query $query): string => $query->getStatement(), $migration->getSql());
    }

    private function migrationOn(Connection $connection): Version20261226170000
    {
        return new Version20261226170000($connection, new NullLogger());
    }

    /** @param list<int|null> $teamIds the team of each stored result */
    private function databaseWithTeams(array $teamIds): Connection
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $connection->executeStatement('CREATE TABLE bzowl_match_result (id INTEGER PRIMARY KEY, team_id INTEGER NULL)');
        foreach ($teamIds as $teamId) {
            $connection->insert('bzowl_match_result', ['team_id' => $teamId]);
        }

        return $connection;
    }
}
