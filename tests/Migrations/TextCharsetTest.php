<?php

declare(strict_types=1);

namespace App\Tests\Migrations;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * MySQL's utf8mb3 (also called utf8) cannot store an emoji: saving one is an
 * error 500. The other tests run on SQLite, which stores everything, so this
 * test reads the migrations instead.
 */
final class TextCharsetTest extends TestCase
{
    private const string WANTED = 'utf8mb4 utf8mb4_general_ci';
    private const string CHARSET = 'CHARACTER SET (\w+)(?: COLLATE (\w+))?';

    /** From here on every migration names the right character set itself. */
    private const string CONVERSION = 'Version20261225200000';

    /**
     * One collation for all, too: MySQL refuses to compare two columns whose
     * collations differ.
     */
    public function testEveryTableStoresEmoji(): void
    {
        $tables = [];
        foreach ($this->statements() as [, $sql]) {
            if (preg_match('/^CREATE TABLE (\w+)/', $sql, $table) === 1) {
                $tables[$table[1]] = preg_match('/\) DEFAULT ' . self::CHARSET . '/', $sql, $charset) === 1
                    ? $this->charset($charset)
                    : 'not named';
            } elseif (preg_match('/^ALTER TABLE (\w+) (?:CONVERT TO|DEFAULT) ' . self::CHARSET . '/', $sql, $match) === 1) {
                $tables[$match[1]] = $this->charset(array_slice($match, 1));
            } elseif (preg_match('/^DROP TABLE (\w+)/', $sql, $table) === 1) {
                unset($tables[$table[1]]);
            }
        }

        self::assertArrayHasKey('bzowl_message', $tables);
        self::assertSame([], array_filter($tables, static fn (string $charset): bool => $charset !== self::WANTED));
    }

    /** A column without a character set of its own takes the one of its table. */
    public function testNoNewColumnNamesAnotherCharacterSet(): void
    {
        $others = [];
        foreach ($this->statements() as [$version, $sql]) {
            preg_match_all('/' . self::CHARSET . '/i', $sql, $charsets, PREG_SET_ORDER);
            foreach ($charsets as $charset) {
                if ($version >= self::CONVERSION && $this->charset($charset) !== self::WANTED) {
                    $others[] = $version . ': ' . $sql;
                }
            }
        }

        self::assertSame([], $others);
    }

    /** @param array<int, string> $match */
    private function charset(array $match): string
    {
        return trim($match[1] . ' ' . ($match[2] ?? ''));
    }

    /** @return list<array{string, string}> the version and the SQL of every statement, oldest first */
    private function statements(): array
    {
        $files = glob(dirname(__DIR__, 2) . '/migrations/Version*.php') ?: [];
        sort($files);

        $statements = [];
        foreach ($files as $file) {
            require_once $file;
            $version = basename($file, '.php');
            $class = 'DoctrineMigrations\\' . $version;
            $migration = new $class(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), new NullLogger());
            self::assertInstanceOf(AbstractMigration::class, $migration);
            $migration->up(new Schema());
            foreach ($migration->getSql() as $query) {
                $statements[] = [$version, $query->getStatement()];
            }
        }

        return $statements;
    }
}
