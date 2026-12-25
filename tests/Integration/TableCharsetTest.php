<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Doctrine writes the character set of a new table into its migration. Without
 * this setting it takes the one of the connection, whatever DATABASE_URL says.
 */
final class TableCharsetTest extends KernelTestCase
{
    public function testAGeneratedTableStoresEmoji(): void
    {
        $options = self::getContainer()->get(Connection::class)->createSchemaManager()->createSchemaConfig()->getDefaultTableOptions();

        self::assertSame('utf8mb4', $options['charset'] ?? null);
        self::assertSame('utf8mb4_general_ci', $options['collation'] ?? null);
    }
}
