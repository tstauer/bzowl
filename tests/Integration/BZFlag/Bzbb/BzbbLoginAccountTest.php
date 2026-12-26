<?php

declare(strict_types=1);

namespace App\Tests\Integration\BZFlag\Bzbb;

use App\Entity\UserEntity;
use App\Enum\UserStatusEnum;
use App\Integration\BZFlag\Bzbb\BzbbApiService;
use App\Integration\BZFlag\Bzbb\BzbbAuthenticator;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;

/** What a login changes in the accounts, with the real database: names are unique there. */
final class BzbbLoginAccountTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->entityManager->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
    }

    public function testALoginGetsItsForumNameFromAnOlderAccount(): void
    {
        $older = $this->account('forum-1', 'Wanted name');
        $player = $this->account('forum-2', 'Name before');

        $loggedIn = $this->logIn('forum-2', 'Wanted name');

        self::assertSame($player->id, $loggedIn->id);
        self::assertSame('Wanted name', $this->storedName($player));
        self::assertSame('Wanted name_' . $older->id, $this->storedName($older));
    }

    public function testAFirstLoginGetsItsForumNameFromAnOlderAccount(): void
    {
        $older = $this->account(null, 'Wanted name');

        $loggedIn = $this->logIn('forum-3', 'Wanted name');

        self::assertSame('Wanted name', $this->storedName($loggedIn));
        self::assertSame('Wanted name_' . $older->id, $this->storedName($older));
    }

    /** The matches and messages of a player who comes back are in the old account. */
    public function testALoginBringsADeletedAccountBack(): void
    {
        $player = $this->account('forum-4', 'Comes back');
        $player->status = UserStatusEnum::DELETED;
        $this->entityManager->flush();

        $loggedIn = $this->logIn('forum-4', 'Comes back');

        self::assertSame($player->id, $loggedIn->id);
        self::assertSame('active', $this->entityManager->getConnection()->fetchOne('SELECT status FROM bzowl_user WHERE id = ?', [$player->id]));
    }

    private function account(?string $bzbbId, string $name): UserEntity
    {
        $user = new UserEntity();
        $user->bzbbId = $bzbbId;
        $user->username = $name;
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }

    private function logIn(string $bzbbId, string $forumName): UserEntity
    {
        $forum = new MockHttpClient(new MockResponse(sprintf("TOKGOOD: %s\nBZID: %s %s\n", $forumName, $bzbbId, $forumName)));
        $router = static::getContainer()->get(UrlGeneratorInterface::class);
        $authenticator = new BzbbAuthenticator(
            new BzbbApiService($forum, $router, new NullLogger()),
            $this->entityManager,
            new NullLogger(),
            $router,
            [],
        );

        $request = new Request(['token' => 'test_token', 'username' => $forumName]);
        $user = $authenticator->authenticate($request)->getBadge(UserBadge::class)->getUser();
        self::assertInstanceOf(UserEntity::class, $user);

        return $user;
    }

    private function storedName(UserEntity $user): string
    {
        return (string) $this->entityManager->getConnection()->fetchOne('SELECT username FROM bzowl_user WHERE id = ?', [$user->id]);
    }
}
