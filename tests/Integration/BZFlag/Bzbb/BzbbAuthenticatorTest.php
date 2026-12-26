<?php

declare(strict_types=1);

namespace App\Tests\Integration\BZFlag\Bzbb;

use App\Entity\UserEntity;
use App\Enum\UserStatusEnum;
use App\Integration\BZFlag\Bzbb\BzbbAuthenticator;
use App\Integration\BZFlag\Bzbb\BzbbApiService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationServiceException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

class BzbbAuthenticatorTest extends TestCase
{
    private HttpClientInterface&Stub $httpClient;
    private BzbbApiService $bzbbApi;
    private EntityManagerInterface&Stub $entityManager;
    private LoggerInterface $logger;
    private UrlGeneratorInterface&Stub $router;
    private array $groupConfiguration;
    private BzbbAuthenticator $authenticator;

    protected function setUp(): void
    {
        $this->httpClient = $this->createStub(HttpClientInterface::class);
        $this->router = $this->createStub(UrlGeneratorInterface::class);
        $this->logger = $this->createStub(LoggerInterface::class);

        $this->bzbbApi = new BzbbApiService(
            $this->httpClient,
            $this->router,
            $this->logger
        );

        $this->entityManager = $this->createStub(EntityManagerInterface::class);
        $this->groupConfiguration = [
            'admin' => ['roles' => ['ROLE_ADMIN']],
        ];

        $this->authenticator = new BzbbAuthenticator(
            $this->bzbbApi,
            $this->entityManager,
            $this->logger,
            $this->router,
            $this->groupConfiguration
        );
    }

    #[TestWith([UserStatusEnum::LOGIN_DISABLED])]
    #[TestWith([UserStatusEnum::DELETED])]
    public function testAuthenticateRejectsAnAccountThatIsNotActive(UserStatusEnum $status): void
    {
        $request = new Request(['token' => 'test_token', 'username' => 'disabled']);
        $request->attributes->set('_route', 'app_login_check');
        $request->server->set('REMOTE_ADDR', '127.0.0.1');

        $response = $this->createStub(ResponseInterface::class);
        $response->method('getContent')->willReturn("BZID: 12345 disabled\nTOKGOOD: disabled");

        $this->httpClient->method('request')->willReturn($response);

        $user = new UserEntity();
        $user->username = 'disabled';
        $user->status = $status;

        $userRepository = $this->createStub(EntityRepository::class);
        $userRepository->method('findOneBy')
            ->willReturn($user);

        $this->entityManager->method('getRepository')
            ->willReturn($userRepository);

        $passport = $this->authenticator->authenticate($request);
        $userBadge = $passport->getBadge(UserBadge::class);

        $this->expectException(CustomUserMessageAuthenticationException::class);
        $this->expectExceptionMessage('Login is disabled.');

        $userBadge->getUser();
    }

    public function testDisabledUserIsNotLoggedAsSuccessfulLogin(): void
    {
        $messages = [];
        $logger = $this->createStub(LoggerInterface::class);
        $logger->method('info')->willReturnCallback(
            static function (string $message) use (&$messages): void {
                $messages[] = $message;
            }
        );
        $authenticator = new BzbbAuthenticator(
            $this->bzbbApi,
            $this->entityManager,
            $logger,
            $this->router,
            $this->groupConfiguration
        );

        $request = new Request(['token' => 'test_token', 'username' => 'disabled']);
        $request->attributes->set('_route', 'app_login_check');

        $response = $this->createStub(ResponseInterface::class);
        $response->method('getContent')->willReturn("BZID: 12345 disabled\nTOKGOOD: disabled");
        $this->httpClient->method('request')->willReturn($response);

        $user = new UserEntity();
        $user->username = 'disabled';
        $user->status = UserStatusEnum::LOGIN_DISABLED;
        $userRepository = $this->createStub(EntityRepository::class);
        $userRepository->method('findOneBy')->willReturn($user);
        $this->entityManager->method('getRepository')->willReturn($userRepository);

        $passport = $authenticator->authenticate($request);
        try {
            $passport->getBadge(UserBadge::class)->getUser();
        } catch (CustomUserMessageAuthenticationException) {
        }

        $this->assertNotContains('Login successful for user {username}', $messages);
    }

    public function testSuccessLogsTheLoggedInUser(): void
    {
        $user = new UserEntity();
        $user->username = 'player';
        $token = $this->createStub(TokenInterface::class);
        $token->method('getUser')->willReturn($user);
        $this->router->method('generate')->willReturn('/');

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())
            ->method('info')
            ->with('Login successful for user {username}', ['username' => 'player']);
        $authenticator = new BzbbAuthenticator(
            $this->bzbbApi,
            $this->entityManager,
            $logger,
            $this->router,
            $this->groupConfiguration
        );

        $authenticator->onAuthenticationSuccess(new Request(), $token, 'main');
    }

    public function testAuthenticateBindsTokenToPublicClientIp(): void
    {
        $requestedUrl = $this->authenticateAndCaptureBzbbUrl('8.8.4.4');

        $this->assertStringContainsString('checktokens=player@8.8.4.4%3Dtest_token', $requestedUrl);
    }

    public function testAuthenticateSkipsIpBindingForPrivateClientIp(): void
    {
        $requestedUrl = $this->authenticateAndCaptureBzbbUrl('192.168.1.10');

        $this->assertStringContainsString('checktokens=player%3Dtest_token', $requestedUrl);
    }

    public function testAuthenticateIgnoresForwardedForFromUntrustedClient(): void
    {
        $requestedUrl = $this->authenticateAndCaptureBzbbUrl('8.8.4.4', ['HTTP_X_FORWARDED_FOR' => '1.1.1.1']);

        $this->assertStringContainsString('@8.8.4.4%3D', $requestedUrl);
        $this->assertStringNotContainsString('1.1.1.1', $requestedUrl);
    }

    public function testValidationDoesNotLogTheToken(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->atLeastOnce())
            ->method('debug')
            ->with($this->anything(), $this->callback(
                static fn (array $context): bool => !str_contains(json_encode($context), 'secret_token')
            ));

        $response = $this->createStub(ResponseInterface::class);
        $response->method('getContent')->willReturn('TOKBAD: player');
        $httpClient = $this->createStub(HttpClientInterface::class);
        $httpClient->method('request')->willReturn($response);

        $bzbbApi = new BzbbApiService($httpClient, $this->router, $logger);

        $this->assertNull($bzbbApi->validateToken('secret_token', 'player', '8.8.4.4', []));
    }

    public function testFailureResponseDoesNotExposeInternalExceptionMessage(): void
    {
        $exception = new AuthenticationServiceException('SQLSTATE[HY000] connection refused');

        $response = $this->authenticator->onAuthenticationFailure(new Request(), $exception);

        $this->assertSame(403, $response->getStatusCode());
        $this->assertStringNotContainsString('SQLSTATE', $response->getContent());
    }

    public function testFailureResponseShowsCustomUserMessage(): void
    {
        $exception = new CustomUserMessageAuthenticationException('Login is disabled.');

        $response = $this->authenticator->onAuthenticationFailure(new Request(), $exception);

        $this->assertStringContainsString('Login is disabled.', $response->getContent());
    }

    /**
     * @param array<string, string> $extraServer
     */
    private function authenticateAndCaptureBzbbUrl(string $remoteAddr, array $extraServer = []): string
    {
        $request = new Request(
            ['token' => 'test_token', 'username' => 'player'],
            server: ['REMOTE_ADDR' => $remoteAddr] + $extraServer,
        );
        $request->attributes->set('_route', 'app_login_check');

        $response = $this->createStub(ResponseInterface::class);
        $response->method('getContent')->willReturn("BZID: 12345 player\nTOKGOOD: player");

        $requestedUrl = null;
        $this->httpClient->method('request')->willReturnCallback(
            static function (string $method, string $url) use (&$requestedUrl, $response) {
                $requestedUrl = $url;

                return $response;
            }
        );

        $this->authenticator->authenticate($request);

        $this->assertNotNull($requestedUrl);

        return $requestedUrl;
    }
}
