<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\TeamEntity;
use App\Entity\TeamInvitationEntity;
use App\Entity\UserEntity;
use App\Enum\InvitationStatusEnum;
use App\Enum\PermissionEnum;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The invited player answers on the inviting team's page: a notice right
 * under its head, only for them, loaded in a frame since it differs per
 * viewer (the user, 2026-11-06; design/daylight pages team-invited*).
 */
final class TeamInvitationNoticeTest extends WebTestCase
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

    public function testAnInvitedPlayerSeesTheInvitationOnTheTeamPage(): void
    {
        $invitation = $this->persistInvitation();

        $notice = $this->noticeFor($invitation->invitedUser, $invitation->team);

        self::assertSame('Invitation', $notice->filter('h2')->text());
        // It ends to the minute, so day, time and zone (design/daylight README).
        self::assertMatchesRegularExpression('/^\w{3} \d{1,2} \w{3} \d{4}, \d\d:\d\d UTC$/', $notice->filter('p time')->text());
        self::assertStringStartsWith($invitation->inviter->username . ' invited you to this team. It expires on ', $notice->filter('p')->first()->text());
        self::assertSame(
            [
                ['Accept', sprintf('/teams/invitations/%d/accept', $invitation->id)],
                ['Decline', sprintf('/teams/invitations/%d/decline', $invitation->id)],
            ],
            $notice->filter('.invitation-actions a')->each(static fn(Crawler $a): array => [$a->filter('.btn__label')->text(), $a->attr('href')]),
        );
        self::assertSame(
            'Accept the invitation from ' . $invitation->team->name,
            $notice->filter('.invitation-actions a')->first()->text(),
        );
    }

    public function testTheTeamPageHasTheInvitationAnchorBeforeTheFrameLoads(): void
    {
        // The message links to …/show#invitation: the id must be there at once.
        $invitation = $this->persistInvitation();
        $this->logInAs($invitation->invitedUser);

        $crawler = $this->client->request('GET', sprintf('/teams/%d/show', $invitation->team->id));

        $frame = $crawler->filter('turbo-frame#invitation');
        self::assertCount(1, $frame);
        self::assertSame(sprintf('/teams/%d/invitation-notice', $invitation->team->id), $frame->attr('src'));
        self::assertNull($frame->attr('loading'));
    }

    public function testTheFrameTargetsTheWholePage(): void
    {
        // Accept and Decline open their own pages, not the frame.
        $invitation = $this->persistInvitation();

        $frame = $this->frameFor($invitation->invitedUser, $invitation->team);

        self::assertSame('_top', $frame->attr('target'));
    }

    public function testAPlayerOnATeamSeesTheWayOutAndDeclineOnly(): void
    {
        $invitation = $this->persistInvitation();
        $ownTeam = $this->persistTeam($this->persistUser());
        $invitation->invitedUser->team = $ownTeam;
        $ownTeam->members->add($invitation->invitedUser);
        $this->entityManager->flush();

        $notice = $this->noticeFor($invitation->invitedUser, $invitation->team);

        self::assertSame(
            sprintf('You are on %s. To accept this invitation, leave %s first.', $ownTeam->name, $ownTeam->name),
            $notice->filter('p')->eq(1)->text(),
        );
        self::assertSame(['Decline'], $notice->filter('.invitation-actions a .btn__label')->each(static fn(Crawler $a): string => $a->text()));
    }

    public function testTheWayOutLinksToTheOwnTeam(): void
    {
        // Leave sits on the player's own team page (the frontend review, 2026-11-07).
        $invitation = $this->persistInvitation();
        $ownTeam = $this->persistTeam($this->persistUser());
        $invitation->invitedUser->team = $ownTeam;
        $ownTeam->members->add($invitation->invitedUser);
        $this->entityManager->flush();

        $notice = $this->noticeFor($invitation->invitedUser, $invitation->team);

        // A team name never breaks inside (design/daylight).
        self::assertSame([$ownTeam->name, $ownTeam->name], $notice->filter('p')->eq(1)->filter('.nobr')->each(static fn(Crawler $n): string => $n->text()));
        self::assertSame(
            [sprintf('/teams/%d/show', $ownTeam->id), sprintf('/teams/%d/leave', $ownTeam->id)],
            $notice->filter('p')->eq(1)->filter('a')->each(static fn(Crawler $a): ?string => $a->attr('href')),
        );
    }

    public function testACaptainIsToldToHandTheCaptaincyOverFirst(): void
    {
        $invitation = $this->persistInvitation();
        $captain = $invitation->invitedUser;
        $ownTeam = $this->persistTeam($captain);
        $member = $this->persistUser();
        $member->team = $ownTeam;
        $ownTeam->members->add($member);
        $this->entityManager->flush();

        $notice = $this->noticeFor($captain, $invitation->team, [PermissionEnum::TEAM_CAPTAIN_EDIT->value]);

        self::assertSame(
            sprintf('You are the captain of %s. To accept this invitation, hand the captaincy to another member, then leave %s.', $ownTeam->name, $ownTeam->name),
            $notice->filter('p')->eq(1)->text(),
        );
        $handOver = $notice->filter('p')->eq(1)->filter('a')->last()->attr('href');
        self::assertSame(sprintf('/teams/%d/edit#captain-field', $ownTeam->id), $handOver);

        // The link lands on the whole field, label included (the frontend review, 2026-11-06).
        $edit = $this->client->request('GET', sprintf('/teams/%d/edit', $ownTeam->id));
        self::assertSame('Captain', $edit->filter('#captain-field label')->first()->text());
        self::assertCount(1, $edit->filter('#captain-field select'));
    }

    public function testACaptainWhoMayNotEditIsToldToAskAnAdmin(): void
    {
        $invitation = $this->persistInvitation();
        $captain = $invitation->invitedUser;
        $ownTeam = $this->persistTeam($captain);
        $member = $this->persistUser();
        $member->team = $ownTeam;
        $ownTeam->members->add($member);
        $this->entityManager->flush();

        $notice = $this->noticeFor($captain, $invitation->team);

        self::assertStringEndsWith('Ask an admin to make another member captain.', $notice->filter('p')->eq(1)->text());
        self::assertCount(1, $notice->filter('p')->eq(1)->filter('a'));
    }

    public function testAMemberOfTheTeamSeesNoInvitation(): void
    {
        $invitation = $this->persistInvitation();

        $frame = $this->frameFor($invitation->inviter, $invitation->team);

        self::assertCount(0, $frame->filter('section'));
    }

    public function testAPlayerWithoutAnInvitationGetsAnEmptyFrame(): void
    {
        $invitation = $this->persistInvitation();

        $frame = $this->frameFor($this->persistUser(), $invitation->team);

        self::assertCount(0, $frame->filter('section'));
    }

    public function testAVisitorHasNoFrame(): void
    {
        $invitation = $this->persistInvitation();

        $crawler = $this->client->request('GET', sprintf('/teams/%d/show', $invitation->team->id));

        self::assertCount(0, $crawler->filter('turbo-frame#invitation'));
    }

    public function testTheNoticeIsNotCacheable(): void
    {
        $invitation = $this->persistInvitation();

        $this->frameFor($invitation->invitedUser, $invitation->team);

        self::assertStringContainsString('private', (string) $this->client->getResponse()->headers->get('Cache-Control'));
    }

    public function testAWithdrawnInvitationSaysSo(): void
    {
        $invitation = $this->persistInvitation();
        $invitation->status = InvitationStatusEnum::REVOKED;
        $this->entityManager->flush();

        $notice = $this->noticeFor($invitation->invitedUser, $invitation->team);

        self::assertSame('Invitation ended', $notice->filter('h2')->text());
        self::assertSame($invitation->inviter->username . ' withdrew this invitation.', $notice->filter('p')->text());
        self::assertCount(0, $notice->filter('.invitation-actions'));
    }

    public function testADeclinedInvitationSaysSo(): void
    {
        $invitation = $this->persistInvitation();
        $invitation->status = InvitationStatusEnum::DECLINED;
        $this->entityManager->flush();

        $notice = $this->noticeFor($invitation->invitedUser, $invitation->team);

        self::assertSame('You declined this invitation.', $notice->filter('p')->text());
    }

    public function testAnExpiredInvitationSaysWhen(): void
    {
        $invitation = $this->persistInvitation();
        $invitation->expiresAt = new DateTimeImmutable('-1 hour');
        $this->entityManager->flush();

        $notice = $this->noticeFor($invitation->invitedUser, $invitation->team);

        self::assertStringStartsWith('This invitation expired on ', $notice->filter('p')->text());
        self::assertCount(1, $notice->filter('p time'));
    }

    /** The reason shows for 30 days after the end, then the page is quiet (the user, 2026-11-07). */
    public function testAnInvitationDeclinedLongAgoShowsNothing(): void
    {
        $invitation = $this->persistInvitation();
        $invitation->status = InvitationStatusEnum::DECLINED;
        $invitation->respondedAt = new DateTimeImmutable('-31 days');
        $this->entityManager->flush();

        self::assertCount(0, $this->frameFor($invitation->invitedUser, $invitation->team)->filter('section'));
    }

    public function testAnInvitationExpiredLongAgoShowsNothing(): void
    {
        $invitation = $this->persistInvitation();
        $invitation->createdAt = new DateTimeImmutable('-40 days');
        $invitation->expiresAt = new DateTimeImmutable('-31 days');
        $this->entityManager->flush();

        self::assertCount(0, $this->frameFor($invitation->invitedUser, $invitation->team)->filter('section'));
    }

    public function testAnInvitationThatEndedWithinThirtyDaysStillSaysWhy(): void
    {
        $invitation = $this->persistInvitation();
        $invitation->status = InvitationStatusEnum::DECLINED;
        $invitation->respondedAt = new DateTimeImmutable('-29 days');
        $this->entityManager->flush();

        $notice = $this->noticeFor($invitation->invitedUser, $invitation->team);

        self::assertSame('You declined this invitation.', $notice->filter('p')->text());
    }

    /** After Accept the same place says so, green (the user, 2026-11-07). */
    public function testAnAcceptedInvitationSaysSo(): void
    {
        $invitation = $this->persistInvitation();
        $invitation->status = InvitationStatusEnum::ACCEPTED;
        $invitation->respondedAt = new DateTimeImmutable('-1 minute');
        $this->entityManager->flush();

        $notice = $this->noticeFor($invitation->invitedUser, $invitation->team);

        self::assertStringContainsString('alert--success', (string) $notice->attr('class'));
        self::assertSame('Invitation accepted', $notice->filter('h2')->text());
        self::assertSame('You accepted this invitation.', $notice->filter('p')->text());
        self::assertCount(0, $notice->filter('.invitation-actions'));
    }

    public function testAnInvitationAcceptedLongAgoShowsNothing(): void
    {
        $invitation = $this->persistInvitation();
        $invitation->status = InvitationStatusEnum::ACCEPTED;
        $invitation->respondedAt = new DateTimeImmutable('-31 days');
        $this->entityManager->flush();

        self::assertCount(0, $this->frameFor($invitation->invitedUser, $invitation->team)->filter('section'));
    }

    public function testATeamNameIsEscaped(): void
    {
        $invitation = $this->persistInvitation();
        $invitation->team->name = 'A&B <i>x</i> ' . bin2hex(random_bytes(3));
        $this->entityManager->flush();

        $this->noticeFor($invitation->invitedUser, $invitation->team);

        self::assertStringNotContainsString('<i>x</i>', (string) $this->client->getResponse()->getContent());
    }

    /** @param list<string> $permissions more than TEAM_VIEW */
    private function noticeFor(UserEntity $user, TeamEntity $team, array $permissions = []): Crawler
    {
        $notice = $this->frameFor($user, $team, $permissions)->filter('section');
        self::assertCount(1, $notice);

        return $notice;
    }

    /** @param list<string> $permissions more than TEAM_VIEW */
    private function frameFor(UserEntity $user, TeamEntity $team, array $permissions = []): Crawler
    {
        $this->logInAs($user, $permissions);
        $crawler = $this->client->request('GET', sprintf('/teams/%d/invitation-notice', $team->id));
        self::assertResponseIsSuccessful();
        $frame = $crawler->filter('turbo-frame#invitation');
        self::assertCount(1, $frame);

        return $frame;
    }

    private function persistInvitation(): TeamInvitationEntity
    {
        $captain = $this->persistUser();
        $team = $this->persistTeam($captain);

        $invitation = new TeamInvitationEntity();
        $invitation->team = $team;
        $invitation->inviter = $captain;
        $invitation->invitedUser = $this->persistUser();
        $this->entityManager->persist($invitation);
        $this->entityManager->flush();

        return $invitation;
    }

    private function persistTeam(UserEntity $captain): TeamEntity
    {
        $team = new TeamEntity($captain);
        $team->name = 'notice-' . bin2hex(random_bytes(4));
        $team->members->add($captain);
        $captain->team = $team;
        $this->entityManager->persist($team);
        $this->entityManager->flush();

        return $team;
    }

    private function persistUser(): UserEntity
    {
        $user = new UserEntity();
        $user->username = 'notice-' . bin2hex(random_bytes(4));
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }

    /** @param list<string> $permissions more than TEAM_VIEW */
    private function logInAs(UserEntity $user, array $permissions = []): void
    {
        // A real login gets them from the group mapping in config/services.yaml.
        $user->setPermissions([PermissionEnum::TEAM_VIEW->value, ...$permissions]);
        $this->entityManager->flush();
        $this->client->request('GET', '/login/test/' . $user->username);
        self::assertResponseRedirects('/');
    }
}
