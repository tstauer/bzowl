<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\TeamEntity;
use App\Entity\TeamInvitationEntity;
use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The team's pending invitations (the lazy frame on the team page) name the
 * team an invited player is on, since anyone may be invited
 * (design/daylight page team-captain).
 */
final class TeamInvitationsFragmentTest extends WebTestCase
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

    public function testAPendingInvitationNamesTheTeamOfTheInvitedPlayer(): void
    {
        $invitation = $this->persistInvitation();
        $otherTeam = $this->persistTeam($this->persistUser());
        $otherTeam->name = 'Whole-Name';
        $this->join($invitation->invitedUser, $otherTeam);

        $item = $this->itemFor($invitation);

        self::assertSame('on ' . $otherTeam->name, $item->filter('.team-invitations__team')->text());
        self::assertSame($otherTeam->name, $item->filter('.team-invitations__team .nobr')->text());
    }

    public function testALongCallsignBreaksAtItsSeams(): void
    {
        $invitation = $this->persistInvitation();
        $invitation->invitedUser->username = 'xX_NightmarePaintballTank_Xx';
        $this->entityManager->flush();

        self::assertStringContainsString('Paintball<wbr></wbr>Tank', $this->itemFor($invitation)->filter('.team-invitations__name')->html());
    }

    /**
     * "invited by candido.herzog 2 days ago; expires in 5 days": both times
     * relative (design/daylight README "Team page: Pending invitations"), so
     * the browser writes them from now on every view.
     */
    public function testTheTimesAreRelative(): void
    {
        $invitation = $this->persistInvitation();

        $meta = $this->itemFor($invitation)->filter('.team-invitations__meta');

        self::assertMatchesRegularExpression('/^invited by \S+ \S.*; expires \S/', $meta->text());
        self::assertSame(['age', 'age'], $meta->filter('time')->each(static fn(Crawler $time): string => (string) $time->attr('data-when-style-value')));
    }

    /** Each invited player with avatar and callsign (README "Team page: Pending invitations"). */
    public function testEachInvitedPlayerHasTheirAvatarFirst(): void
    {
        $invitation = $this->persistInvitation();

        $item = $this->itemFor($invitation);

        self::assertSame('avatar', $item->children()->first()->attr('class'));
        self::assertSame(mb_strtoupper(mb_substr($invitation->invitedUser->username, 0, 1)), $item->filter('.avatar')->text());
    }

    public function testAPlayerOnNoTeamHasNoTeamLine(): void
    {
        $invitation = $this->persistInvitation();

        self::assertCount(0, $this->itemFor($invitation)->filter('.team-invitations__team'));
    }

    public function testADeactivatedTeamCountsAsNoTeam(): void
    {
        $invitation = $this->persistInvitation();
        $otherTeam = $this->persistTeam($this->persistUser());
        $this->join($invitation->invitedUser, $otherTeam);
        $otherTeam->isDeactivated = true;
        $this->entityManager->flush();

        self::assertCount(0, $this->itemFor($invitation)->filter('.team-invitations__team'));
    }

    public function testTheTeamNameIsEscaped(): void
    {
        $invitation = $this->persistInvitation();
        $otherTeam = $this->persistTeam($this->persistUser());
        $otherTeam->name = 'A&B <i>x</i> ' . bin2hex(random_bytes(3));
        $this->join($invitation->invitedUser, $otherTeam);

        $this->itemFor($invitation);

        self::assertStringNotContainsString('<i>x</i>', (string) $this->client->getResponse()->getContent());
    }

    public function testWithNoneTheCaptainReadsWhereToInvite(): void
    {
        $captain = $this->persistUser();
        $team = $this->persistTeam($captain);

        $empty = $this->emptyLineFor($captain, $team);

        self::assertSame(
            'No pending invitations. To invite a player, open their page under Players and choose “Invite to team”.',
            $empty->text(),
        );
        self::assertSame('/users', $empty->filter('a')->attr('href'));
        self::assertSame('Players', $empty->filter('a')->text());
    }

    public function testWithNoneAMemberWhoMayNotInviteReadsOnlyThatThereAreNone(): void
    {
        $team = $this->persistTeam($this->persistUser());
        $member = $this->persistUser();
        $this->join($member, $team);

        self::assertSame('No pending invitations.', $this->emptyLineFor($member, $team)->text());
    }

    public function testWithNoneAnAdminOfAnotherTeamReadsOnlyThatThereAreNone(): void
    {
        // "Invite to Team" on a player's page invites to the admin's own team, not this one.
        $team = $this->persistTeam($this->persistUser());
        $admin = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => 'admin1']);
        self::assertNotNull($admin, 'The test database must contain the fixture persona "admin1".');
        self::assertNotSame($team, $admin->team);

        self::assertSame('No pending invitations.', $this->emptyLineFor($admin, $team)->text());
    }

    /**
     * Only the captain or an admin revokes (design/daylight README "Player
     * page: last seen, time zone, joined, invite"): a member who may invite
     * sees the invitation, with their name, but no Revoke.
     */
    public function testOnlyTheCaptainSeesRevoke(): void
    {
        $invitation = $this->persistInvitation();
        $member = $this->persistUser();
        $this->join($member, $invitation->team);
        $invitation->inviter = $member;
        $this->entityManager->flush();

        foreach ([$member, $invitation->team->owner] as $viewer) {
            // A real login gets them from the group mapping in config/services.yaml.
            $viewer->setPermissions([PermissionEnum::TEAM_VIEW->value, PermissionEnum::TEAM_INVITE_CREATE->value, PermissionEnum::TEAM_INVITATION_REVOKE->value]);
        }
        $this->entityManager->flush();

        $revokeFor = function (UserEntity $viewer) use ($invitation): int {
            $this->client->request('GET', '/login/test/' . $viewer->username);
            $crawler = $this->client->request('GET', sprintf('/teams/%d/invitations', $invitation->team->id));
            self::assertCount(1, $crawler->filter('.team-invitations__item'));

            return $crawler->filter(sprintf('form[action="/teams/invitations/%d/revoke"]', $invitation->id))->count();
        };

        self::assertSame(0, $revokeFor($member));
        self::assertSame(1, $revokeFor($invitation->team->owner));
    }

    private function emptyLineFor(UserEntity $viewer, TeamEntity $team): Crawler
    {
        // A real login gets it from the group mapping in config/services.yaml.
        $viewer->setPermissions(array_unique([...$viewer->getPermissions(), PermissionEnum::TEAM_VIEW->value]));
        $this->entityManager->flush();
        $this->client->request('GET', '/login/test/' . $viewer->username);
        self::assertResponseRedirects('/');

        $crawler = $this->client->request('GET', sprintf('/teams/%d/invitations', $team->id));
        self::assertResponseIsSuccessful();
        $empty = $crawler->filter('.team-invitations__none');
        self::assertCount(1, $empty);

        return $empty;
    }

    private function itemFor(TeamInvitationEntity $invitation): Crawler
    {
        $captain = $invitation->inviter;
        // A real login gets it from the group mapping in config/services.yaml.
        $captain->setPermissions([PermissionEnum::TEAM_VIEW->value]);
        $this->entityManager->flush();
        $this->client->request('GET', '/login/test/' . $captain->username);
        self::assertResponseRedirects('/');

        $crawler = $this->client->request('GET', sprintf('/teams/%d/invitations', $invitation->team->id));
        self::assertResponseIsSuccessful();
        $item = $crawler->filter('.team-invitations__item');
        self::assertCount(1, $item);

        return $item;
    }

    private function join(UserEntity $player, TeamEntity $team): void
    {
        $player->team = $team;
        $team->members->add($player);
        $this->entityManager->flush();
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
        $team->name = 'fragment-' . bin2hex(random_bytes(4));
        $team->members->add($captain);
        $captain->team = $team;
        $this->entityManager->persist($team);
        $this->entityManager->flush();

        return $team;
    }

    private function persistUser(): UserEntity
    {
        $user = new UserEntity();
        $user->username = 'fragment-' . bin2hex(random_bytes(4));
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }
}
