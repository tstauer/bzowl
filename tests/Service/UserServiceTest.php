<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\UserEntity;
use App\Enum\MatchTypeEnum;
use App\Integration\BZFlag\Bzbb\BzbbApiService;
use App\Repository\MatchParticipationRepository;
use App\Repository\UserPresenceRepository;
use App\Repository\UserRepository;
use App\Service\ActivityScore;
use App\Service\ListPaginator;
use App\Service\EloCalculator;
use App\Service\EloParameters;
use App\Service\UserService;
use DateInterval;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class UserServiceTest extends TestCase
{
    private function makeService(?MatchParticipationRepository $participationRepository = null): UserService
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
            $participationRepository ?? $this->createStub(MatchParticipationRepository::class),
            new ActivityScore(),
            new EloCalculator(new EloParameters()),
        );
    }

    /**
     * The profile shows how active a player is now (the last 45 days, the
     * window team activity uses) and how many matches they played in total.
     */
    public function testProfileShowsRecentActivityAndMatchesPlayed(): void
    {
        $now = new DateTimeImmutable('2026-10-05T09:00:00+00:00');
        $user = new UserEntity();
        $user->id = 7;
        $user->username = 'kestrel';

        $participationRepository = $this->createMock(MatchParticipationRepository::class);
        $participationRepository->expects($this->once())->method('findActivityRowsBetween')
            ->with(new DateTimeImmutable('2026-08-21T09:00:00+00:00'), $now, [7])
            ->willReturn([
                ['userId' => 7, 'username' => 'kestrel', 'type' => MatchTypeEnum::OFFICIAL, 'duration' => new DateInterval('PT30M')],
                ['userId' => 7, 'username' => 'kestrel', 'type' => MatchTypeEnum::FUN, 'duration' => new DateInterval('PT15M')],
            ]);
        $participationRepository->expects($this->once())->method('countParticipations')->with(7)->willReturn(12);

        $viewData = $this->makeService($participationRepository)->getProfileViewData($user, false, $now);

        $this->assertEqualsWithDelta(3.0, $viewData->activity, 0.0001);
        $this->assertSame(12, $viewData->matchesPlayed);
    }

    public function testPlainViewDataCarriesNoActivity(): void
    {
        $user = new UserEntity();
        $user->id = 7;
        $user->username = 'kestrel';

        $viewData = $this->makeService()->getViewData($user, false);

        $this->assertNull($viewData->activity);
        $this->assertNull($viewData->matchesPlayed);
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
