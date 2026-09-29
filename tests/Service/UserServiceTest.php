<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\UserEntity;
use App\Integration\BZFlag\Bzbb\BzbbApiService;
use App\Repository\UserPresenceRepository;
use App\Repository\UserRepository;
use App\Service\ListPaginator;
use App\Service\UserService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class UserServiceTest extends TestCase
{
    private function makeService(): UserService
    {
        $bzbbApiService = new BzbbApiService(
            $this->createStub(HttpClientInterface::class),
            $this->createStub(UrlGeneratorInterface::class),
            $this->createStub(LoggerInterface::class),
        );

        return new UserService(
            $this->createStub(EntityManagerInterface::class),
            $this->createStub(LoggerInterface::class),
            $this->createStub(UserRepository::class),
            $bzbbApiService,
            $this->createStub(UserPresenceRepository::class),
            'PT3M',
            new ListPaginator(),
        );
    }

    public function testGetViewDataPopulatesBzbbProfileUrlWhenBzbbIdSet(): void
    {
        $user = new UserEntity();
        $user->id = 1;
        $user->username = 'ts';
        $user->bzbbId = '1194';

        $viewData = $this->makeService()->getViewData($user, false);

        $this->assertSame('1194', $viewData->bzbbId);
        $this->assertSame(
            'https://forums.bzflag.org/memberlist.php?mode=viewprofile&u=1194',
            $viewData->bzbbProfileUrl,
        );
    }

    public function testGetViewDataLeavesBzbbProfileUrlNullWhenBzbbIdNull(): void
    {
        $user = new UserEntity();
        $user->id = 2;
        $user->username = 'admin';
        $user->bzbbId = null;

        $viewData = $this->makeService()->getViewData($user, false);

        $this->assertNull($viewData->bzbbId);
        $this->assertNull($viewData->bzbbProfileUrl);
    }
}
