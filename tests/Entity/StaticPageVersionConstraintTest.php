<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/** Two admins save the same page at the same moment: the database takes one version with that number. */
final class StaticPageVersionConstraintTest extends KernelTestCase
{
    public function testAPageHasEachNumberOnce(): void
    {
        $connection = static::getContainer()->get('doctrine')->getConnection();
        $connection->beginTransaction();
        try {
            $row = ['number' => 1, 'raw_content' => 'a', 'content' => '<p>a</p>', 'created_at' => '2027-03-01 18:00:00'];
            $connection->insert('bzowl_static_page_version', ['page' => '/Rules/', ...$row]);
            $connection->insert('bzowl_static_page_version', ['page' => '/FAQ/', ...$row]);

            $this->expectException(UniqueConstraintViolationException::class);

            $connection->insert('bzowl_static_page_version', ['page' => '/Rules/', ...$row]);
        } finally {
            $connection->rollBack();
        }
    }
}
