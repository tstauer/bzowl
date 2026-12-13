<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Message\SendUnreadMessagesEmailMessage;
use App\MessageHandler\SendUnreadMessagesEmailMessageHandler;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/** An operator who empties MAILER_DSN while e-mails wait: they end quietly instead of failing. */
final class EmailWithoutMailServerTest extends KernelTestCase
{
    private string $dsn;

    protected function setUp(): void
    {
        $this->dsn = $_ENV['MAILER_DSN'];
        $_ENV['MAILER_DSN'] = $_SERVER['MAILER_DSN'] = '';
    }

    protected function tearDown(): void
    {
        $_ENV['MAILER_DSN'] = $_SERVER['MAILER_DSN'] = $this->dsn;
        parent::tearDown();
    }

    public function testAWaitingEmailEndsQuietly(): void
    {
        $handler = static::getContainer()->get(SendUnreadMessagesEmailMessageHandler::class);

        $handler(new SendUnreadMessagesEmailMessage(0));

        $this->expectNotToPerformAssertions();
    }
}
