<?php

declare(strict_types=1);

namespace App\Subscriber;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Exception\InvalidCsrfTokenException;

/**
 * A post refused by #[IsCsrfTokenValid] answers "forbidden" (403).
 *
 * Symfony throws a login error for it, so the firewall would send a player
 * who is already logged in to the external login. With Turbo that redirect
 * to another website shows nothing, and the button seems dead.
 */
final readonly class InvalidCsrfTokenSubscriber
{
    // Before the firewall turns login errors into a redirect (priority 1).
    #[AsEventListener(event: KernelEvents::EXCEPTION, priority: 2)]
    public function answerWithForbidden(ExceptionEvent $event): void
    {
        if (!$event->getThrowable() instanceof InvalidCsrfTokenException) {
            return;
        }

        // Without the original as "previous": the firewall looks there too.
        $event->setThrowable(new AccessDeniedHttpException('Invalid CSRF token.'));
    }
}
