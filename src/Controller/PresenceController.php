<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\UserEntity;
use App\Repository\UserPresenceRepository;
use DateTimeImmutable;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Presence heartbeat: assets/controllers/presence_controller.js sends a beacon
 * every minute while a logged-in player's tab is visible. Independent of page
 * caching — a cached page still runs the script.
 *
 * A beacon can outlive its page and arrive after a login switch with the old,
 * already destroyed session cookie. So anonymous callers get a plain 401
 * instead of the firewall's login redirect, and the response never carries a
 * session cookie (see App\Subscriber\PresenceSessionCookieSubscriber), which
 * would otherwise overwrite the browser's new session.
 */
final class PresenceController extends AbstractController
{
    public const string ROUTE = 'app_presence_ping';

    #[Route('/presence', name: self::ROUTE, methods: ['POST'])]
    public function ping(
        Request $request,
        #[CurrentUser] ?UserEntity $user,
        UserPresenceRepository $presenceRepository,
    ): Response {
        if ($user === null) {
            return new Response(null, Response::HTTP_UNAUTHORIZED);
        }

        // The endpoint can only mark the caller as online, so a forged request
        // could do little harm; still, only our own pages may send it.
        // SameSite session cookies cover older browsers without Fetch Metadata.
        if (!$this->isSameOrigin($request)) {
            return new Response(null, Response::HTTP_FORBIDDEN);
        }

        $presenceRepository->touch($user, new DateTimeImmutable());

        $response = new Response(null, Response::HTTP_NO_CONTENT);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    private function isSameOrigin(Request $request): bool
    {
        $fetchSite = $request->headers->get('Sec-Fetch-Site');
        if ($fetchSite !== null) {
            return $fetchSite === 'same-origin';
        }

        $origin = $request->headers->get('Origin');

        return $origin === null || $origin === $request->getSchemeAndHttpHost();
    }
}
