<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\PathEntity;
use App\Entity\TeamEntity;
use App\Entity\TeamInvitationEntity;
use App\Entity\UserEntity;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The avatar in the header opens the account menu on every page
 * (docs/design/daylight.md, "Header").
 */
final class AccountMenuTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        // One kernel (and DBAL connection) across requests: the entities
        // created below live only inside the transaction rolled back on teardown.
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

    public function testTheMenuOfAPlayerWithOpenInvitationsLeadsToThem(): void
    {
        $player = $this->persistUser();
        $this->persistInvitation($this->persistTeam(), $player);
        $this->logInAs($player->username);

        $crawler = $this->client->request('GET', '/news');

        $entry = $crawler->filter('#account-menu a')->reduce(
            static fn($link): bool => trim($link->text()) === 'Team invitations',
        );
        self::assertCount(1, $entry);
        self::assertSame('/teams/invitations', $entry->attr('href'));
    }

    public function testOnlyTheMenuLogsOut(): void
    {
        $this->logInAs($this->persistUser()->username);
        $link = (string) $this->client->request('GET', '/news')->filter('#account-menu li a')->last()->attr('href');

        // Another site's link or picture, and the address without its token.
        foreach ([[$link, 'cross-site'], ['/logout', 'same-origin']] as [$url, $from]) {
            $this->client->request('GET', $url, server: ['HTTP_SEC_FETCH_SITE' => $from]);
            self::assertResponseStatusCodeSame(403, $from);
            $this->client->request('GET', '/news');
            self::assertSelectorExists('#account-menu');
        }

        $this->client->request('GET', $link, server: ['HTTP_SEC_FETCH_SITE' => 'same-origin']);
        self::assertResponseRedirects();
        $this->client->request('GET', '/news');
        self::assertSelectorNotExists('#account-menu');
    }

    public function testTheOldAddressLogsOutFromThisSiteOnly(): void
    {
        $old = new PathEntity();
        $old->setTitle('Logout')
            ->setRequestPath('/old-logout-' . bin2hex(random_bytes(4)) . '/')
            ->setAddon('logoutSystem');
        $this->entityManager->persist($old);
        $this->entityManager->flush();
        $this->logInAs($this->persistUser()->username);

        $this->client->request('GET', $old->getRequestPath());

        self::assertStringContainsString('/logout?_csrf_token=', (string) $this->client->getResponse()->headers->get('Location'));
    }

    public function testAPlayerWithoutTeamOrInvitationsSeesTheFixedEntries(): void
    {
        // Team invitations is a fixed entry, also with none open.
        $player = $this->persistUser();
        $this->logInAs($player->username);

        $crawler = $this->client->request('GET', '/news');

        self::assertSame(
            ['My profile', 'Team invitations', 'Log out'],
            $crawler->filter('#account-menu li a')->each(static fn($link): string => trim($link->text())),
        );
        self::assertSame(
            sprintf('/users/%d/show', $player->id),
            $crawler->filter('#account-menu li a')->first()->attr('href'),
        );
        self::assertStringStartsWith('/logout?_csrf_token=', (string) $crawler->filter('#account-menu li a')->last()->attr('href'));
        self::assertSelectorTextSame('#account-menu .account-menu__signed', 'Signed in as ' . $player->username);
    }

    public function testAMemberSeesTheTeamBetweenProfileAndInvitations(): void
    {
        $team = $this->persistTeam();
        $player = $team->owner;
        $player->team = $team;
        $this->entityManager->flush();
        $this->logInAs($player->username);

        $crawler = $this->client->request('GET', '/news');

        $links = $crawler->filter('#account-menu li a');
        // The hidden comma keeps "My team" and the name apart when read aloud.
        self::assertSame('My team, ' . $team->name, $links->eq(1)->text());
        self::assertSame($team->name, $links->eq(1)->filter('.account-menu__team')->text());
        self::assertSame(sprintf('/teams/%d/show', $team->id), $links->eq(1)->attr('href'));
        self::assertSame('Team invitations', trim($links->eq(2)->text()));
    }

    public function testADeactivatedTeamIsNoTeamInTheMenu(): void
    {
        $team = $this->persistTeam();
        $team->isDeactivated = true;
        $player = $team->owner;
        $player->team = $team;
        $this->entityManager->flush();
        $this->logInAs($player->username);

        $crawler = $this->client->request('GET', '/news');

        self::assertSame(
            ['My profile', 'Team invitations', 'Log out'],
            $crawler->filter('#account-menu li a')->each(static fn($link): string => trim($link->text())),
        );
    }

    public function testOnlyAdminsGetToTheLeaguesPages(): void
    {
        $this->logInAs('admin1');
        $links = $this->client->request('GET', '/news')->filter('#account-menu li a');
        self::assertSame(['Pages', '/pages'], [trim($links->eq($links->count() - 2)->text()), $links->eq($links->count() - 2)->attr('href')]);

        $this->logInAs('referee1');
        self::assertCount(0, $this->client->request('GET', '/news')->filter('#account-menu a[href="/pages"]'));
    }

    public function testTheAvatarButtonOpensTheClosedMenu(): void
    {
        // A disclosure with a list of links, not role="menu".
        $player = $this->persistUser();
        $this->logInAs($player->username);

        $crawler = $this->client->request('GET', '/news');

        $button = $crawler->filter('header button.account__user');
        self::assertCount(1, $button);
        self::assertSame('false', $button->attr('aria-expanded'));
        self::assertSame('account-menu', $button->attr('aria-controls'));
        self::assertSame($player->username . ', your account', $button->attr('aria-label'));
        self::assertSame(strtoupper($player->username[0]), $button->filter('.avatar')->text());
        self::assertNotNull($crawler->filter('#account-menu')->attr('hidden'));
        self::assertSelectorNotExists('#account-menu[role="menu"]');
    }

    public function testTheNavigationListNoLongerGreets(): void
    {
        // The account menu says who is signed in; the list keeps only the pages.
        $player = $this->persistUser();
        $this->logInAs($player->username);

        $this->client->request('GET', '/news');

        self::assertSelectorNotExists('.nav .nav__user');
        self::assertSelectorTextNotContains('.nav', 'Hello');
    }

    public function testAVisitorHasNoAccountMenu(): void
    {
        $this->client->request('GET', '/news');

        self::assertSelectorNotExists('.account__user');
        self::assertSelectorNotExists('#account-menu');
        self::assertSelectorExists('.nav__user--login');
    }

    private function persistUser(): UserEntity
    {
        $user = new UserEntity();
        $user->username = 'account-menu-' . bin2hex(random_bytes(4));
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }

    private function persistTeam(): TeamEntity
    {
        $team = new TeamEntity($this->persistUser());
        $team->name = 'account-menu-' . bin2hex(random_bytes(6));
        $this->entityManager->persist($team);
        $this->entityManager->flush();

        return $team;
    }

    private function persistInvitation(TeamEntity $team, UserEntity $invitedUser): TeamInvitationEntity
    {
        $invitation = new TeamInvitationEntity();
        $invitation->team = $team;
        $invitation->inviter = $team->owner;
        $invitation->invitedUser = $invitedUser;
        $this->entityManager->persist($invitation);
        $this->entityManager->flush();

        return $invitation;
    }

    private function logInAs(string $username): void
    {
        $this->client->request('GET', '/login/test/' . $username);
        self::assertResponseRedirects('/');
        $this->client->followRedirect();
    }
}
