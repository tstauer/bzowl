<?php

declare(strict_types=1);

namespace App\Integration\BZFlag\Bzbb;

use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use App\Enum\UserStatusEnum;
use App\Integration\BZFlag\Bzbb\BzbbApiService;
use App\Security\LoginReturn;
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
    public function supports(Request $request): bool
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

        // BZBB binds the token to the IP of the browser that logged in. Behind a
        // reverse proxy this resolves X-Forwarded-For only for trusted proxies
        // (SYMFONY_TRUSTED_PROXIES), so clients cannot spoof it.
        $clientIp = $request->getClientIp();

        $groups = array_keys($this->groupConfiguration);

        $userData = $this->bzbbApi->validateToken($token, $username, $clientIp, $groups);

        if (!$userData) {
            $this->logger->info('Failed login attempt for user {username}', [
                'username' => $username,
            ]);
            throw new CustomUserMessageAuthenticationException(
                'Validation failed. Invalid token or IP address mismatch.'
            );
        }

        $bzbbId = (string)$userData['bzid'];

        $userBadge = new UserBadge($bzbbId, function (string $userIdentifier) use ($userData) {
            $userRepo = $this->entityManager->getRepository(UserEntity::class);
            $now = new DateTimeImmutable();

            // Try to find the user by their external BZBB ID
            $user = $userRepo->findOneBy(['bzbbId' => $userIdentifier]);

            // First login: create the user
            if (!$user) {
                $user = new UserEntity();
                $user->bzbbId = $userIdentifier;
                $user->setPassword(null);
                $user->createdAt = $now;
            }

            // A deleted player who comes back finds their matches and messages.
            // To keep someone out, an admin disables the login.
            if ($user->status === UserStatusEnum::DELETED) {
                $user->status = UserStatusEnum::ACTIVE;
                $this->logger->info('The login of {username} brought a deleted account back', [
                    'username' => $user->username,
                ]);
            }

            if ($user->status !== UserStatusEnum::ACTIVE) {
                $this->logger->info(
                    'User "{username}" tried to login but got rejected: the account is {status}',
                    [
                        'status' => $user->status->value,
                        'username' => $user->username,
                    ]
                );
                throw new CustomUserMessageAuthenticationException('Login is disabled.');
            }

            // Sync user data
            $user->lastLoginAt = $now;
            $forumName = $userData['username'] ?? 'user_'.$userIdentifier;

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

            $this->entityManager->wrapInTransaction(function () use ($user, $forumName): void {
                $this->freeName($forumName, $user);
                $user->username = $forumName;
                $this->entityManager->persist($user);
            });

            return $user;
        });

        $this->logger->info('BZBB accepted the login token of {username}', [
            'username' => $userData['username'] ?? $username,
        ]);

        return new SelfValidatingPassport($userBadge);
    }

    /**
     * The forum decides whose name it is. An account that still has it, such
     * as one whose player was renamed there and has not logged in since, gets
     * its number added: "Name_12".
     */
    private function freeName(string $name, UserEntity $newHolder): void
    {
        $holder = $this->entityManager->getRepository(UserEntity::class)->findOneBy(['username' => $name]);
        if ($holder === null || $holder === $newHolder) {
            return;
        }

        $holder->username = $name.'_'.$holder->id;
        // Now, not together with the new holder: names are unique at every moment.
        $this->entityManager->flush();
        $this->logger->info('The name {username} went to another account at login', [
            'username' => $name,
            'previousHolder' => $holder->id,
        ]);
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): Response
    {
        $user = $token->getUser();
        $this->logger->info('Login successful for user {username}', [
            'username' => $user instanceof UserEntity ? $user->username : $token->getUserIdentifier(),
        ]);

        return new RedirectResponse(LoginReturn::take($request) ?? $this->router->generate('app_home'));
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        // The message key is safe to show; getMessage() may carry internal details
        // of exceptions that are not CustomUserMessageAuthenticationExceptions.
        $message = strtr($exception->getMessageKey(), $exception->getMessageData());

        return new Response('Authentication Failed: '.$message, 403);
    }

    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        LoginReturn::toRefusedPage($request);

        // Not by way of app_login: that returns to the page with the link.
        return new RedirectResponse($this->bzbbApi->getAuthorizationUrl());
    }
}
