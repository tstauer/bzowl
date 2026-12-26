<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\MessageEntity;
use App\Entity\MessageRecipientEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Repository\MessageRepository;
use App\Repository\UserRepository;
use App\Service\MessageService;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Back on the team page after removing a member, a notice says it is done,
 * that the player was told in the remover's name, and how to undo it
 * (design/daylight: "Team: a notice after removing a member"). The page stays
 * the same for every viewer: the notice loads in a private frame, worked out
 * from the message the website sent (the user, 2026-11-14).
 */
final class TeamMemberRemovedNoticeTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->entityManager->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
    }

    public function testTheRemoverSeesWhoWasRemovedWithALinkToTheMessage(): void
    {
        $captain = $this->fixturePersona('teamleader1');
        $member = $this->fixturePersona('player2');
        $team = $this->persistTeam($captain, $member);
        $this->logInAs('teamleader1');

        $this->removeMember($team, $member);

        self::assertResponseRedirects(sprintf('/teams/%d/show?removed=%d', $team->id, $member->id));
        $page = $this->client->followRedirect();
        $frame = $page->filter('turbo-frame#member-removed');
        self::assertCount(1, $frame);
        self::assertSame('status', $frame->attr('role'), 'a live region before the notice arrives');
        self::assertSame('_top', $frame->attr('target'));
        self::assertSame('', trim($frame->html()), 'the page itself holds no per-viewer text');

        $notice = $this->notice($frame->attr('src'));
        self::assertSame(sprintf('player2 was removed from %s', $team->name), $notice->filter('.alert__title')->text());
        $body = $notice->filter('.alert__body > p')->eq(1);
        self::assertSame('We sent player2 a private message in your name. Removed by mistake? Invite them again.', $body->text());
        self::assertSame(
            [
                ['player2', sprintf('/users/%d/show', $member->id)],
                ['private message', sprintf('/messages/%d/show', $this->removalMessage($captain)->id)],
            ],
            $body->filter('a')->each(static fn(Crawler $a): array => [$a->text(), $a->attr('href')]),
        );
    }

    /** Records the intent: the session already makes Symfony answer privately. */
    public function testTheNoticeIsNeverStoredByASharedCache(): void
    {
        [$team, $member] = $this->removePlayer2();

        $this->client->request('GET', $this->noticePath($team, $member));

        self::assertResponseIsSuccessful();
        self::assertTrue($this->client->getResponse()->headers->hasCacheControlDirective('private'));
        self::assertFalse($this->client->getResponse()->headers->hasCacheControlDirective('public'));
    }

    public function testTheTeamPageWithoutTheHintLoadsNoNotice(): void
    {
        [$team] = $this->removePlayer2();

        $page = $this->client->request('GET', sprintf('/teams/%d/show', $team->id));

        self::assertCount(0, $page->filter('turbo-frame#member-removed'));
    }

    public function testAHintThatIsNoIdIsNotFound(): void
    {
        [$team] = $this->removePlayer2();

        $this->client->request('GET', sprintf('/teams/%d/show?removed=0', $team->id));

        self::assertResponseStatusCodeSame(404);
    }

    public function testAnotherViewerGetsAnEmptyFrame(): void
    {
        [$team, $member] = $this->removePlayer2();
        $this->logInAs('player1');

        $this->assertEmptyFrame($this->noticePath($team, $member));
    }

    public function testAPlayerStillOnTheTeamShowsNothing(): void
    {
        // A hint made up by hand: a website notice went to them, but they never left.
        $captain = $this->fixturePersona('teamleader1');
        $team = $this->persistTeam($captain, $member = $this->fixturePersona('player2'));
        $notice = new MessageEntity();
        $notice->subject = 'A notice from the website';
        $notice->addressedUsers->add($member);
        static::getContainer()->get(MessageService::class)->createMessage($captain, $notice);
        $this->logInAs('teamleader1');

        $this->assertEmptyFrame($this->noticePath($team, $member));
    }

    public function testTheNoticeBelongsToTheTeamTheMemberLeft(): void
    {
        // The same hint on another team's page must not say they were removed from that one.
        [$team, $member] = $this->removePlayer2();
        $this->notice($this->noticePath($team, $member));
        $otherTeam = $this->persistTeam($this->fixturePersona('player1'));

        $this->assertEmptyFrame($this->noticePath($otherTeam, $member));
    }

    public function testATeamNameIsEscaped(): void
    {
        $captain = $this->fixturePersona('teamleader1');
        $member = $this->fixturePersona('player2');
        $team = $this->persistTeam($captain, $member);
        $team->name = '<b>R&D</b>';
        $this->entityManager->flush();
        $this->logInAs('teamleader1');
        $this->removeMember($team, $member);

        $notice = $this->notice($this->noticePath($team, $member));

        self::assertSame('player2 was removed from <b>R&D</b>', $notice->filter('.alert__title')->text());
        self::assertCount(0, $notice->filter('b'));
    }

    public function testADeactivatedTeamHasNoNotice(): void
    {
        [$team, $member] = $this->removePlayer2();
        $this->entityManager->createQuery('UPDATE ' . TeamEntity::class . ' t SET t.isDeactivated = true WHERE t.id = :id')
            ->setParameter('id', $team->id)
            ->execute();

        $this->client->request('GET', $this->noticePath($team, $member));

        self::assertResponseStatusCodeSame(404);
    }

    public function testAMemberBackOnTheTeamShowsNothing(): void
    {
        [$team, $member] = $this->removePlayer2();
        $member = $this->entityManager->find(UserEntity::class, $member->id);
        $team = $this->entityManager->find(TeamEntity::class, $team->id);
        $member->team = $team;
        $team->members->add($member);
        $this->entityManager->flush();

        $this->assertEmptyFrame($this->noticePath($team, $member));
    }

    public function testAfterFifteenMinutesTheFrameIsEmpty(): void
    {
        [$team, $member, $captain] = $this->removePlayer2();
        $this->entityManager->createQuery('UPDATE ' . MessageEntity::class . ' m SET m.sentAt = :then WHERE m.id = :id')
            ->setParameter('then', new DateTimeImmutable('-16 minutes'), Types::DATETIME_UTC_IMMUTABLE)
            ->setParameter('id', $this->removalMessage($captain)->id)
            ->execute();

        $this->assertEmptyFrame($this->noticePath($team, $member));
    }

    public function testAMessageTheCaptainWroteIsNotTheWebsitesNotice(): void
    {
        // Only the website's own message counts, never one a person typed (it has a one-time key).
        [$team, $member, $captain] = $this->removePlayer2();
        $this->entityManager->createQuery('UPDATE ' . MessageEntity::class . ' m SET m.submissionKey = :key WHERE m.id = :id')
            ->setParameter('key', str_repeat('a', 32))
            ->setParameter('id', $this->removalMessage($captain)->id)
            ->execute();

        $this->assertEmptyFrame($this->noticePath($team, $member));
    }

    public function testADeletedCopyKeepsTheNoticeWithoutTheLink(): void
    {
        [$team, $member, $captain] = $this->removePlayer2();
        $this->entityManager->createQuery('UPDATE ' . MessageRecipientEntity::class . ' r SET r.isDeleted = true WHERE r.message = :message AND r.user = :user')
            ->setParameter('message', $this->removalMessage($captain)->id)
            ->setParameter('user', $captain->id)
            ->execute();

        $body = $this->notice($this->noticePath($team, $member))->filter('.alert__body > p')->eq(1);

        self::assertSame('We sent player2 a private message in your name. Removed by mistake? Invite them again.', $body->text());
        self::assertSame(['player2'], $body->filter('a')->each(static fn(Crawler $a): string => $a->text()));
    }

    /** @return array{TeamEntity, UserEntity, UserEntity} team, removed member, captain (logged in) */
    private function removePlayer2(): array
    {
        $captain = $this->fixturePersona('teamleader1');
        $member = $this->fixturePersona('player2');
        $team = $this->persistTeam($captain, $member);
        $this->logInAs('teamleader1');
        $this->removeMember($team, $member);
        self::assertResponseRedirects();

        return [$team, $member, $captain];
    }

    private function noticePath(TeamEntity $team, UserEntity $member): string
    {
        return sprintf('/teams/%d/member-removed-notice?removed=%d', $team->id, $member->id);
    }

    private function assertEmptyFrame(string $src): void
    {
        $crawler = $this->client->request('GET', $src);
        self::assertResponseIsSuccessful();
        $frame = $crawler->filter('turbo-frame#member-removed');
        self::assertCount(1, $frame);
        self::assertSame('', trim($frame->html()));
    }

    private function notice(?string $src): Crawler
    {
        self::assertNotNull($src);
        $crawler = $this->client->request('GET', $src);
        self::assertResponseIsSuccessful();
        $notice = $crawler->filter('turbo-frame#member-removed .alert--success');
        self::assertCount(1, $notice);

        return $notice;
    }

    private function removeMember(TeamEntity $team, UserEntity $member): void
    {
        $crawler = $this->client->request('GET', sprintf('/teams/%d/members/%d/remove', $team->id, $member->id));
        self::assertResponseIsSuccessful();
        $this->client->submit($crawler->selectButton('Remove from team')->form());
    }

    private function removalMessage(UserEntity $sender): MessageEntity
    {
        $message = static::getContainer()->get(MessageRepository::class)->findOneBy(['sender' => $sender->id], ['id' => 'DESC']);
        self::assertNotNull($message);

        return $message;
    }

    private function persistTeam(UserEntity $captain, UserEntity ...$members): TeamEntity
    {
        $team = new TeamEntity($captain);
        $team->name = 'removed-notice-' . bin2hex(random_bytes(4));
        foreach ([$captain, ...$members] as $user) {
            $user->team = $team;
            $team->members->add($user);
        }
        $this->entityManager->persist($team);
        $this->entityManager->flush();

        return $team;
    }

    private function fixturePersona(string $username): UserEntity
    {
        $user = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => $username]);
        self::assertNotNull($user, sprintf('The test database must contain the fixture persona "%s".', $username));

        return $user;
    }

    private function logInAs(string $username): void
    {
        $this->client->request('GET', '/login/test/' . $username);
        self::assertResponseRedirects('/');
    }
}
