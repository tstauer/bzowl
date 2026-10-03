<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Security\TestLoginAuthenticator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;

final class TestLoginAuthenticatorTest extends TestCase
{
    public static function provideSupportsDecisions(): iterable
    {
        yield 'dev with flag supports the test route' => ['dev', true, 'app_login_test', true];
        yield 'test with flag supports the test route' => ['test', true, 'app_login_test', true];
        yield 'dev without flag ignores the route' => ['dev', false, 'app_login_test', false];
        yield 'test without flag ignores the route' => ['test', false, 'app_login_test', false];
        yield 'prod with flag still refuses (the flag alone must never enable it)' => ['prod', true, 'app_login_test', false];
        yield 'prod without flag refuses' => ['prod', false, 'app_login_test', false];
        yield 'the BZBB callback route stays with the BZBB authenticator' => ['dev', true, 'app_login_check', false];
        yield 'regular pages are untouched' => ['dev', true, 'app_home', false];
    }

    #[DataProvider('provideSupportsDecisions')]
    public function testSupports(string $environment, bool $flag, string $route, bool $expected): void
    {
        $authenticator = new TestLoginAuthenticator(
            $this->createStub(LoggerInterface::class),
            $this->createStub(UrlGeneratorInterface::class),
            $environment,
            $flag,
        );

        $request = new Request();
        $request->attributes->set('_route', $route);

        self::assertSame($expected, $authenticator->supports($request));
    }

    public function testAuthenticateResolvesThePassportByFixtureUsername(): void
    {
        $authenticator = $this->authenticator('dev', true);

        $request = new Request();
        $request->attributes->set('_route', 'app_login_test');
        $request->attributes->set('username', 'admin1');

        $passport = $authenticator->authenticate($request);

        $badge = $passport->getBadge(UserBadge::class);
        self::assertNotNull($badge);
        self::assertSame('admin1', $badge->getUserIdentifier());
    }

    public function testSuccessRedirectsToHomeLikeTheBzbbFlow(): void
    {
        $router = $this->createStub(UrlGeneratorInterface::class);
        $router->method('generate')->willReturn('/');

        $authenticator = new TestLoginAuthenticator(
            $this->createStub(LoggerInterface::class),
            $router,
            'dev',
            true,
        );

        $response = $authenticator->onAuthenticationSuccess(
            new Request(),
            $this->createStub(TokenInterface::class),
            'main',
        );

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame('/', $response->getTargetUrl());
    }

    public function testFailureAnswersWith403SoSpecsFailVisiblyOnUnknownPersonas(): void
    {
        $authenticator = $this->authenticator('dev', true);

        $response = $authenticator->onAuthenticationFailure(
            new Request(),
            new AuthenticationException('unknown user'),
        );

        self::assertSame(403, $response->getStatusCode());
        self::assertSame('Test login failed: An authentication exception occurred.', $response->getContent());
        self::assertStringNotContainsString('unknown user', $response->getContent());
    }

    private function authenticator(string $environment, bool $flag): TestLoginAuthenticator
    {
        return new TestLoginAuthenticator(
            $this->createStub(LoggerInterface::class),
            $this->createStub(UrlGeneratorInterface::class),
            $environment,
            $flag,
        );
    }
}
