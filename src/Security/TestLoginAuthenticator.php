<?php

declare(strict_types=1);

namespace App\Security;

use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;

/**
 * Test-only login for automated E2E tests.
 *
 * The BZBB flow cannot be automated: it redirects to an external service and
 * requires real credentials. This authenticator provides a deterministic
 * "log in as fixture user by name" path instead, so Playwright can exercise
 * permission-gated GUI areas (team creation, messaging, admin pages).
 *
 * Security fence (two layers, see config/routes/test_login.yaml for the third):
 *  1. The route is only imported in dev and test environments, so production
 *     answers with a router 404 before any controller code runs.
 *  2. supports() re-checks the environment AND the explicit APP_TEST_LOGIN flag
 *     here, so even an accidental route import in production cannot open a
 *     side door. The flag defaults to false via env processors in
 *     config/services.yaml.
 *
 * No credentials are involved — only a fixture username — so there is nothing
 * to leak. Unknown users fail authentication instead of being created, which
 * keeps personas pinned to the fixture stories.
 */
final class TestLoginAuthenticator extends AbstractAuthenticator
{
    public function __construct(
        private readonly LoggerInterface $logger,
        private readonly UrlGeneratorInterface $router,
        private readonly string $environment,
        private readonly bool $testLoginEnabled,
    ) {
    }

    /**
     * Only run for the test login route, and only while the fence is open.
     */
    public function supports(Request $request): ?bool
    {
        return $request->attributes->get('_route') === 'app_login_test'
            && $this->isEnabled();
    }

    public function authenticate(Request $request): Passport
    {
        $username = (string) $request->attributes->get('username', '');

        $this->logger->info('Test login used for user {username}', [
            'username' => $username,
        ]);

        // UserBadge resolves the username through the entity user provider, so
        // a missing fixture user surfaces as a regular authentication failure.
        return new SelfValidatingPassport(new UserBadge($username));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        // E2E specs navigate onward after login; home is the same target the
        // BZBB authenticator uses, keeping both entry points consistent.
        return new RedirectResponse($this->router->generate('app_home'));
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        // Same as the BZBB authenticator: show the message key, not getMessage(),
        // which may carry internal details.
        $message = strtr($exception->getMessageKey(), $exception->getMessageData());

        return new Response('Test login failed: '.$message, 403);
    }

    private function isEnabled(): bool
    {
        // 'prod' is rejected unconditionally: an operator setting APP_TEST_LOGIN=1
        // in a production env file must still not enable this authenticator.
        return in_array($this->environment, ['dev', 'test'], true) && $this->testLoginEnabled;
    }
}
