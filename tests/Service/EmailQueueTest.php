<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Message\InviteUserToTeamMessage;
use App\Message\SendUnreadMessagesEmailMessage;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * A mail server that hangs holds the worker for a minute per e-mail. The other
 * messages, such as team invitations, go first, so they wait for one at most.
 */
final class EmailQueueTest extends KernelTestCase
{
    #[TestWith([SendUnreadMessagesEmailMessage::class, 'email'])]
    #[TestWith([InviteUserToTeamMessage::class, 'async'])]
    public function testEmailsHaveAQueueOfTheirOwn(string $message, string $transport): void
    {
        $routing = Yaml::parseFile(self::bootKernel()->getProjectDir() . '/config/packages/messenger.yaml')['framework']['messenger']['routing'];

        self::assertSame($transport, $routing[$message]);
        self::assertTrue(static::getContainer()->has('messenger.transport.' . $transport));
    }

    public function testTheWorkerTakesTheOtherMessagesFirst(): void
    {
        $command = Yaml::parseFile(self::bootKernel()->getProjectDir() . '/compose.yml')['services']['worker']['command'];

        self::assertSame(['async', 'email'], \array_slice($command, 3, 2));
    }
}
