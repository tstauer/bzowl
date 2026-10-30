<?php

declare(strict_types=1);

namespace App\Tests\Subscriber;

use App\Subscriber\InvalidCsrfTokenSubscriber;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\InvalidCsrfTokenException;
use Throwable;

/**
 * A refused CSRF token answers "forbidden" instead of sending a logged-in
 * player to the login. The buttons that rely on it are tested through their
 * pages, in tests/Application/TeamInvitationActionPageTest.php.
 */
final class InvalidCsrfTokenSubscriberTest extends TestCase
{
    public function testRefusedTokenBecomesForbidden(): void
    {
        $thrown = $this->afterSubscriber(new InvalidCsrfTokenException('Invalid CSRF token.'));

        self::assertInstanceOf(AccessDeniedHttpException::class, $thrown);
        self::assertSame(403, $thrown->getStatusCode());
        // The firewall also looks at the previous exception, and for this one
        // it would still send the player to the login.
        self::assertNull($thrown->getPrevious());
    }

    public function testOtherExceptionsAreLeftAlone(): void
    {
        $exception = new AuthenticationException('Not logged in.');

        self::assertSame($exception, $this->afterSubscriber($exception));
    }

    private function afterSubscriber(Throwable $exception): Throwable
    {
        $event = new ExceptionEvent(
            $this->createStub(HttpKernelInterface::class),
            Request::create('/teams/invitations/1/accept', 'POST'),
            HttpKernelInterface::MAIN_REQUEST,
            $exception,
        );
        new InvalidCsrfTokenSubscriber()->answerWithForbidden($event);

        return $event->getThrowable();
    }
}
