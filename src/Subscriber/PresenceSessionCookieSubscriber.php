<?php

declare(strict_types=1);

namespace App\Subscriber;

use App\Controller\PresenceController;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * The presence heartbeat must never change the browser's session cookie.
 *
 * A beacon can arrive after a login switch, still carrying the old session
 * cookie. Symfony's SessionListener answers such a request (cookie sent,
 * session empty) with a cookie deletion, which would wipe the new session
 * cookie the browser got in the meantime. The heartbeat only reads the
 * session, so dropping its session Set-Cookie is always safe.
 */
final class PresenceSessionCookieSubscriber
{
    // Runs after Symfony's SessionListener (priority -1000), which sets the cookie.
    #[AsEventListener(event: KernelEvents::RESPONSE, priority: -1010)]
    public function keepSessionCookie(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest()
            || $request->attributes->get('_route') !== PresenceController::ROUTE
            || !$request->hasSession(true)
        ) {
            return;
        }

        $sessionName = $request->getSession()->getName();
        $headers = $event->getResponse()->headers;
        foreach ($headers->getCookies() as $cookie) {
            if ($cookie->getName() === $sessionName) {
                $headers->removeCookie($cookie->getName(), $cookie->getPath(), $cookie->getDomain());
            }
        }
    }
}
