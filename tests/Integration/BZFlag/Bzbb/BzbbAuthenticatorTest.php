<?php

declare(strict_types=1);

namespace App\Tests\Integration\BZFlag\Bzbb;

use App\Entity\UserEntity;
use App\Enum\UserStatusEnum;
use App\Integration\BZFlag\Bzbb\BzbbAuthenticator;
use App\Integration\BZFlag\Bzbb\BzbbApiService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;

use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

class BzbbAuthenticatorTest extends TestCase
{
    private HttpClientInterface $httpClient;
    private BzbbApiService $bzbbApi;
    private EntityManagerInterface $entityManager;
    private LoggerInterface $logger;
    private UrlGeneratorInterface $router;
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

    public function testAuthenticateRejectsDisabledUser(): void
    {
        $request = new Request(['token' => 'test_token', 'username' => 'disabled']);
        $request->attributes->set('_route', 'app_login_check');
        $request->server->set('SERVER_ADDR', '127.0.0.1');

        $response = $this->createStub(ResponseInterface::class);
        $response->method('getContent')->willReturn("BZID: 12345 disabled\nTOKGOOD: disabled");

        $this->httpClient->method('request')->willReturn($response);

        $user = new UserEntity();
        $user->username = 'disabled';
        $user->status = UserStatusEnum::LOGIN_DISABLED;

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
}
