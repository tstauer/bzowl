<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\TeamEntity;
use App\Entity\TeamInvitationEntity;
use App\Entity\UserEntity;
use App\Enum\InvitationStatusEnum;
use App\Enum\PermissionEnum;
use App\Message\InviteUserToTeamMessage;
use App\Message\RevokeTeamInvitationMessage;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Form;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Transport\Receiver\ListableReceiverInterface;

/**
 * The four buttons that answer or send a team invitation: accept, decline,
 * revoke, and invite. Invite and revoke queue a message for the worker;
 * accept and decline run at once. A post that another website makes the
 * browser send must do neither (cross-site request forgery).
 */
final class TeamInvitationActionPageTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;
    private int $invitationId;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        // One kernel (and DBAL connection) across requests: the entities and
        // queued messages live only inside the transaction rolled back on teardown.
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

    public function testInvitedPlayerAcceptsOnTheConfirmPage(): void
    {
        $invitation = $this->persistInvitation();
        [$id, $teamId, $userId] = [$invitation->id, $invitation->team->id, $invitation->invitedUser->id];
        $this->logInAs($invitation->invitedUser);

        $crawler = $this->client->request('GET', sprintf('/teams/invitations/%d/accept', $id));
        $this->client->submit($this->formOf($crawler, 'Accept invitation'));

        // At once, not in the worker: the team page shows the result.
        self::assertResponseRedirects(sprintf('/teams/%d/show', $teamId));
        self::assertSame(InvitationStatusEnum::ACCEPTED, $this->statusOf($id));
        self::assertSame($teamId, $this->entityManager->find(UserEntity::class, $userId)?->team?->id);
        self::assertSame([], $this->queuedMessages());
    }

    public function testInvitedPlayerDeclinesOnTheConfirmPage(): void
    {
        $invitation = $this->persistInvitation();
        [$id, $teamId] = [$invitation->id, $invitation->team->id];
        $this->logInAs($invitation->invitedUser);

        $crawler = $this->client->request('GET', sprintf('/teams/invitations/%d/decline', $id));
        $this->client->submit($this->formOf($crawler, 'Decline invitation'));

        self::assertResponseRedirects(sprintf('/teams/%d/show', $teamId));
        self::assertSame(InvitationStatusEnum::DECLINED, $this->statusOf($id));
        self::assertSame([], $this->queuedMessages());
    }

    public function testCaptainRevokesOnTheTeamPage(): void
    {
        $invitation = $this->persistInvitation();
        // A real login gets it from the group mapping in config/services.yaml.
        $invitation->inviter->setPermissions([PermissionEnum::TEAM_VIEW->value]);
        $this->entityManager->flush();
        $this->logInAs($invitation->inviter);

        // The fragment of the lazy frame on the team page.
        $crawler = $this->client->request('GET', sprintf('/teams/%d/invitations', $invitation->team->id));
        $this->client->submit($this->formOf($crawler, 'Revoke'));

        self::assertResponseRedirects(sprintf('/teams/%d/show', $invitation->team->id));
        self::assertEquals(
            [new RevokeTeamInvitationMessage($invitation->id, $invitation->inviter->id)],
            $this->queuedMessages(),
        );
    }

    public function testCaptainInvitesOnAPlayerProfile(): void
    {
        $captain = $this->persistInvitation()->inviter;
        // A real login gets it from the group mapping in config/services.yaml.
        $captain->setPermissions([PermissionEnum::USER_VIEW->value]);
        $player = $this->persistUser();
        $this->logInAs($captain);

        $crawler = $this->client->request('GET', sprintf('/users/%d/show', $player->id));
        $crawler = $this->client->click($crawler->selectLink('Invite to team')->link());
        // The note is trimmed and kept to 500 characters, whatever the browser sent.
        $this->client->submit($this->formOf($crawler, 'Send invitation'), ['note' => '  ' . str_repeat('x', 520) . '  ']);

        // Back on the player's page, with the hint its notice frame follows (PlayerInvitationNoticeTest).
        self::assertResponseRedirects();
        self::assertStringStartsWith(sprintf('/users/%d/show?_hash=', $player->id), (string) $this->client->getResponse()->headers->get('Location'));
        self::assertEquals(
            [new InviteUserToTeamMessage($captain->team->id, $player->id, $captain->id, str_repeat('x', 500))],
            $this->queuedMessages(),
        );
    }

    /**
     * The page asks first as every such page does (README "Small forms and
     * confirmation pages in the app"): in the .confirm column, the box
     * without a title bar.
     */
    public function testTheInvitePageStandsInTheColumnOfPagesThatAskFirst(): void
    {
        $captain = $this->persistInvitation()->inviter;
        $captain->setPermissions([PermissionEnum::USER_VIEW->value]);
        $player = $this->persistUser();
        $this->logInAs($captain);

        $crawler = $this->client->request('GET', sprintf('/users/%d/invite', $player->id));

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('main .confirm > .card #what-happens'));
        self::assertCount(1, $crawler->filter('.confirm .card__body form .form-actions'));
        // "The invitation expires after 14 days, on Sun 11 Oct." (README "Player page: … invite")
        self::assertSame('day', $crawler->filter('.confirm__list time')->attr('data-when-style-value'));
        // The note is kept after a failed send, and the line under the button says so.
        self::assertSame('Everything you entered is still here.', $crawler->filter('.confirm .send-lines')->attr('data-kept'));
    }

    /**
     * Logged in with every right to the action, but the post carries no token,
     * or it comes from another website.
     *
     * @param array<string, string> $parameters
     * @param array<string, string> $server
     */
    #[DataProvider('provideRefusedPosts')]
    public function testPostWithoutAValidTokenIsRefused(string $action, array $parameters, array $server): void
    {
        [$user, $url] = $this->allowedUserAndUrl($action);
        $this->logInAs($user);

        $this->client->request('POST', $url, $parameters, server: $server);

        self::assertResponseStatusCodeSame(403);
        self::assertSame([], $this->queuedMessages());
        self::assertSame(InvitationStatusEnum::PENDING, $this->statusOf($this->invitationId));
    }

    /**
     * @return iterable<string, array{string, array<string, string>, array<string, string>}>
     */
    public static function provideRefusedPosts(): iterable
    {
        foreach (['accept', 'decline', 'revoke', 'invite'] as $action) {
            yield $action . ' without a token' => [$action, [], []];
            // The token every page carries: only where the post comes from tells
            // it apart. Browsers name that in the Sec-Fetch-Site header.
            yield $action . ' from another website' => [$action, ['_token' => 'csrf-token'], ['HTTP_SEC_FETCH_SITE' => 'cross-site']];
        }
    }

    /**
     * A player whose session ran out is asked to log in, not refused: the
     * actions need the logged-in player before the token is checked.
     */
    #[DataProvider('provideActions')]
    public function testLoggedOutVisitorIsSentToTheLogin(string $action): void
    {
        [, $url] = $this->allowedUserAndUrl($action);

        $this->client->request('POST', $url);

        self::assertStringStartsWith('https://my.bzflag.org/weblogin.php', (string) $this->client->getResponse()->headers->get('Location'));
        self::assertSame([], $this->queuedMessages());
        self::assertSame(InvitationStatusEnum::PENDING, $this->statusOf($this->invitationId));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideActions(): iterable
    {
        foreach (['accept', 'decline', 'revoke', 'invite'] as $action) {
            yield $action => [$action];
        }
    }

    /**
     * The form of a button. Its token field must load
     * assets/controllers/csrf_protection_controller.js, which adds a cookie to
     * the post: once one form in the session sent that cookie, Symfony refuses
     * every later post without it. The script only acts on the stateless
     * placeholder "csrf-token", not on a token from the session. The test
     * client runs no JavaScript and would not notice either mistake.
     */
    private function formOf(Crawler $crawler, string $button): Form
    {
        self::assertResponseIsSuccessful();
        $buttonNode = $crawler->selectButton($button);
        $tokenField = $buttonNode->closest('form')?->filter('input[name="_token"]');
        self::assertSame('csrf-protection', $tokenField?->attr('data-controller'));
        self::assertSame('csrf-token', $tokenField->attr('value'));

        return $buttonNode->form();
    }

    /**
     * @return array{UserEntity, string}
     */
    private function allowedUserAndUrl(string $action): array
    {
        $invitation = $this->persistInvitation();
        $this->invitationId = $invitation->id;

        return match ($action) {
            'accept', 'decline' => [$invitation->invitedUser, sprintf('/teams/invitations/%d/%s', $invitation->id, $action)],
            'revoke' => [$invitation->inviter, sprintf('/teams/invitations/%d/revoke', $invitation->id)],
            'invite' => [$invitation->inviter, sprintf('/users/%d/invite', $this->persistUser()->id)],
            default => self::fail(sprintf('Unknown action "%s".', $action)),
        };
    }

    /** Read again: accept and decline clear the entity manager when done. */
    private function statusOf(int $invitationId): InvitationStatusEnum
    {
        $this->entityManager->clear();

        return $this->entityManager->find(TeamInvitationEntity::class, $invitationId)->status;
    }

    /**
     * @return list<object>
     */
    private function queuedMessages(): array
    {
        $transport = static::getContainer()->get('messenger.transport.async');
        self::assertInstanceOf(ListableReceiverInterface::class, $transport);

        return array_map(
            static fn(Envelope $envelope): object => $envelope->getMessage(),
            iterator_to_array($transport->all(), false),
        );
    }

    /**
     * A pending invitation from the captain of an active team to a player
     * without a team.
     */
    private function persistInvitation(): TeamInvitationEntity
    {
        $captain = $this->persistUser();
        $team = new TeamEntity($captain);
        $team->name = 'invitation-action-' . bin2hex(random_bytes(4));
        $team->members->add($captain);
        $captain->team = $team;
        $this->entityManager->persist($team);

        $invitation = new TeamInvitationEntity();
        $invitation->team = $team;
        $invitation->inviter = $captain;
        $invitation->invitedUser = $this->persistUser();
        $this->entityManager->persist($invitation);
        $this->entityManager->flush();

        return $invitation;
    }

    private function persistUser(): UserEntity
    {
        $user = new UserEntity();
        $user->username = 'invitation-action-' . bin2hex(random_bytes(4));
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }

    private function logInAs(UserEntity $user): void
    {
        $this->client->request('GET', '/login/test/' . $user->username);
        self::assertResponseRedirects('/');
        $this->client->followRedirect();
    }
}
