<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\MailServer;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class MailServerTest extends TestCase
{
    /** Without one, an e-mail would only fail in the worker (the user, 2026-12-12). */
    #[TestWith([''])]
    #[TestWith(['null://null'])]
    #[TestWith(['null://default'])]
    public function testThereIsNone(string $dsn): void
    {
        self::assertFalse(new MailServer($dsn)->isConfigured());
    }

    public function testThereIsOne(): void
    {
        self::assertTrue(new MailServer('smtp://mail.example.org:587')->isConfigured());
    }
}
