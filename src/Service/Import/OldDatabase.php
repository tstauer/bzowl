<?php

declare(strict_types=1);

namespace App\Service\Import;

use App\Exception\ImportStoppedException;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\DBAL\Tools\DsnParser;

/**
 * The database of an old website, only ever read. Its connection has nothing
 * to do with our own, so no query to it reaches a log.
 */
final readonly class OldDatabase
{
    private function __construct(
        private Connection $connection,
        private DateTimeZone $zone,
        /** The account under which game servers reported matches; null when none is known. */
        public ?int $gameServerAccount,
    ) {
    }

    /**
     * @param DateTimeZone $zone of the old website, for the times it did not store in UTC
     *
     * @throws ImportStoppedException when nothing answers at the address
     */
    public static function open(string $address, ?string $password, DateTimeZone $zone, ?int $gameServerAccount = null): self
    {
        $parameters = self::parameters($address);
        if ($password !== null && $password !== '') {
            $parameters['password'] = $password;
        }
        if ($parameters['driver'] === 'pdo_mysql') {
            $parameters['charset'] = 'utf8mb4';
        }

        try {
            $connection = DriverManager::getConnection($parameters);
            if ($parameters['driver'] === 'pdo_mysql') {
                // The same state from the first row to the last, also while the old website goes on.
                $connection->executeStatement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
                $connection->executeStatement('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY');
            } else {
                $connection->beginTransaction();
            }
        } catch (DbalException $exception) {
            // The message of the driver can name the user and the host.
            throw new ImportStoppedException(sprintf('The old database cannot be read (error %s). Check the address, the user, and the password.', $exception->getCode()));
        }

        return new self($connection, $zone, $gameServerAccount);
    }

    /**
     * The console writes the whole command line into the log when a command
     * fails, so a password must not be in it.
     *
     * @throws ImportStoppedException
     */
    public static function refusePassword(string $address): void
    {
        if (isset(self::parameters($address)['password'])) {
            throw new ImportStoppedException('Give the address of the database without the password. The command asks for it.');
        }
    }

    /** @return iterable<int, array<string, mixed>> */
    public function rows(string $sql, int|string ...$parameters): iterable
    {
        return $this->connection->iterateAssociative($sql, $parameters);
    }

    /** @return array<int|string, mixed> the first column => the second one */
    public function pairs(string $sql): array
    {
        return $this->connection->fetchAllKeyValue($sql);
    }

    public function count(string $table): int
    {
        return (int) $this->connection->fetchOne(sprintf('SELECT COUNT(*) FROM `%s`', $table));
    }

    public function hasColumn(string $table, string $column): bool
    {
        try {
            $this->connection->executeQuery(sprintf('SELECT `%s` FROM `%s` WHERE 1 = 0', $column, $table));

            return true;
        } catch (DbalException) {
            return false;
        }
    }

    /** A time in the time zone of the old website, as time(). */
    public function localTime(mixed $stored): ?DateTimeImmutable
    {
        return self::time($stored, $this->zone);
    }

    public function toLocal(DateTimeImmutable $time): DateTimeImmutable
    {
        return $time->setTimezone($this->zone);
    }

    /** Null for an empty date: old databases wrote "0000-00-00 00:00:00" for "never". */
    public static function time(mixed $stored, DateTimeZone $zone = new DateTimeZone('UTC')): ?DateTimeImmutable
    {
        $stored = trim((string) $stored);
        if ($stored === '' || str_starts_with($stored, '0000-00-00')) {
            return null;
        }

        return new DateTimeImmutable($stored, $zone)->setTimezone(new DateTimeZone('UTC'));
    }

    /** @return array<string, mixed> */
    private static function parameters(string $address): array
    {
        try {
            $parameters = new DsnParser(['mysql' => 'pdo_mysql', 'sqlite' => 'pdo_sqlite'])->parse($address);
        } catch (DbalException) {
            $parameters = [];
        }

        return isset($parameters['driver']) ? $parameters : throw new ImportStoppedException('This is not the address of a database. It looks like mysql://user@host:3306/name.');
    }
}
