<?php

declare(strict_types=1);

namespace App\Security;

use App\Service\ServerApiTokenService;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;

/**
 * Lets game servers into the match API: "Authorization: Bearer <token>", with
 * the token an operator got from app:server:token.
 *
 * It runs for every request of the "api" firewall, so nothing below /api/ can
 * be reached without a token, whatever a controller forgets to check.
 */
final class ServerTokenAuthenticator extends AbstractAuthenticator
{
    private const string SCHEME = 'Bearer ';

    public function __construct(
        private readonly ServerApiTokenService $tokenService,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function supports(Request $request): ?bool
    {
        return true;
    }

    public function authenticate(Request $request): Passport
    {
        $header = (string) $request->headers->get('Authorization', '');
        if (strncasecmp($header, self::SCHEME, strlen(self::SCHEME)) !== 0) {
            throw new CustomUserMessageAuthenticationException('Send the server token as "Authorization: Bearer <token>".');
        }

        $server = $this->tokenService->findServer(trim(substr($header, strlen(self::SCHEME))));
        if ($server === null) {
            throw new CustomUserMessageAuthenticationException('The server token is not valid.');
        }

        $user = new MatchServerUser($server);

        return new SelfValidatingPassport(new UserBadge($user->getUserIdentifier(), static fn(): MatchServerUser => $user));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        // No redirect and no session: a game server shows its token with every request.
        return null;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        // Never the token itself: a log file is read by more people than the database.
        $this->logger->notice('Match API request refused: {reason}', [
            'reason' => $exception->getMessageKey(),
            'ip' => $request->getClientIp(),
            'path' => $request->getPathInfo(),
        ]);

        return new JsonResponse(
            [
                'status' => 'error',
                'code' => 'unauthorized',
                'message' => strtr($exception->getMessageKey(), $exception->getMessageData()),
            ],
            Response::HTTP_UNAUTHORIZED,
            ['WWW-Authenticate' => 'Bearer'],
        );
    }
}
