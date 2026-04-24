<?php

declare(strict_types=1);

namespace App\Integration\BZFlag\Bzbb;

use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use App\Enum\UserStatusEnum;
use App\Integration\BZFlag\Bzbb\BzbbApiService;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

final class BzbbAuthenticator extends AbstractAuthenticator implements AuthenticationEntryPointInterface
{
    public function __construct(
        private readonly BzbbApiService $bzbbApi,
        private readonly EntityManagerInterface $entityManager,
        private readonly LoggerInterface $logger,
        private readonly UrlGeneratorInterface $router,
        private readonly array $groupConfiguration,
    ) {
    }

    /**
     * Called on every request to decide if this authenticator should run.
     */
    public function supports(Request $request): ?bool
    {
        // Only run on the callback route AND if we have the token and username
        return $request->attributes->get('_route') === 'app_login_check'
            && $request->query->has('token')
            && $request->query->has('username');
    }

    public function authenticate(Request $request): Passport
    {
        $token = $request->query->get('token');
        $username = $request->query->get('username');

        $serverIp = $request->server->get('SERVER_ADDR');
        if ($request->server->has('X-Forwarded-For')) {
            $serverIp = $request->server->get('X-Forwarded-For');
        }

        $groups = array_keys($this->groupConfiguration);

        // 1. Verify token via the Service (best practice)
        $userData = $this->bzbbApi->validateToken($token, $username, $serverIp, $groups);

        if (!$userData) {
            $this->logger->info('Failed login attempt for user %username%', [
                'username' => $username,
            ]);
            // This exception stops authentication and triggers onAuthenticationFailure
            throw new CustomUserMessageAuthenticationException(
                'Validation failed. Invalid token or IP address mismatch.'
            );
        }

        $bzbbId = (string)$userData['bzid'];

        // 2. Define how to load/create the user
        $userBadge = new UserBadge($bzbbId, function (string $userIdentifier) use ($userData) {
            $userRepo = $this->entityManager->getRepository(UserEntity::class);
            $now = new DateTimeImmutable();

            // Try to find the user by their external BZBB ID
            $user = $userRepo->findOneBy(['bzbbId' => $userIdentifier]);

            // If the user doesn't exist, create him
            if (!$user) {
                $user = new UserEntity();
                $user->bzbbId = $userIdentifier;
                $user->setPassword(null);
                $user->createdAt = $now;
            }

            if ($user->status === UserStatusEnum::LOGIN_DISABLED) {
                $this->logger->info(
                    'User "%username%" tried to login but got rejected due to login disabled for user',
                    [
                        'username' => $user->username,
                    ]
                );
                throw new CustomUserMessageAuthenticationException('Login is disabled.');
            }

            // Sync user data
            $user->lastLoginAt = $now;
            $user->username = $userData['username'] ?? 'user_'.$userIdentifier;

            $allPermissions = [];
            $allRoles = [PermissionEnum::ROLE_USER->value];
            foreach ($this->groupConfiguration as $groupName => $groupConfig) {
                if (in_array($groupName, $userData['groups'], true)) {
                    if (isset($groupConfig['permissions'])) {
                        array_push($allPermissions, ...$groupConfig['permissions']);
                    }
                    if (isset($groupConfig['roles'])) {
                        array_push($allRoles, ...$groupConfig['roles']);
                    }
                }
            }
            $user->setPermissions(array_values(array_unique($allPermissions)));
            $user->setRoles(array_values(array_unique($allRoles)));

            $this->entityManager->persist($user);
            $this->entityManager->flush();

            return $user;
        });

        $this->logger->info('Login successful for user %username%', [
            'username' => $username,
        ]);

        return new SelfValidatingPassport($userBadge);
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        // Redirect to homepage after success
        return new RedirectResponse($this->router->generate('app_home'));
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        // For debugging, or redirect to an error page
        return new Response('Authentication Failed: '.$exception->getMessage(), 403);
    }

    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        $loginUrl = $this->router->generate('app_login');

        return new RedirectResponse($loginUrl);
    }
}
