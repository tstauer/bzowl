<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\MessageEntity;
use App\Entity\TeamEntity;
use App\Entity\TeamInvitationEntity;
use App\Entity\UserEntity;
use App\Enum\InvitationStatusEnum;
use App\Enum\UserStatusEnum;
use App\Message\InviteUserToTeamMessage;
use App\MessageHandler\InviteUserToTeamMessageHandler;
use App\Repository\MessageRepository;
use App\Repository\UserRepository;
use App\Service\MessageService;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Transport\Receiver\ListableReceiverInterface;

/**
 * Back on the player's page after "Invite to team", a status under the
 * breadcrumb follows the invitation, which the worker makes in the background:
 * on its way, late after 2 minutes, invited, or refused with the reason
 * (design/daylight "Invitations: while the invitation is on its way"). The
 * page stays the same for every viewer: the notice loads in a private frame
 * from a signed hint, worked out from the database each time.
 */
final class PlayerInvitationNoticeTest extends WebTestCase
{
    use ClockSensitiveTrait;

    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;
    /** Where the last invite led back to: the player's page with the hint. */
    private ?string $lastLocation = null;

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

    public function testTheInviteLeadsBackToAnEmptyStatusThatLoadsTheNotice(): void
    {
        [$team, $player, $captain] = $this->invitePlayer2();

        $location = (string) $this->client->getResponse()->headers->get('Location');
        self::assertMatchesRegularExpression(
            sprintf('~^/users/%d/show\?_hash=[^&]+&at=\d+&by=%d&invited=%d$~', $player->id, $captain->id, $team->id),
            $location,
        );
        $page = $this->client->followRedirect();
        $frame = $page->filter('turbo-frame#invitation-sending');
        self::assertCount(1, $frame);
        self::assertSame('status', $frame->attr('role'), 'a live region before the notice arrives');
        self::assertSame('', trim($frame->html()), 'the page itself holds no per-viewer text');
        self::assertSame(
            sprintf('/users/%d/invitation-notice?', $player->id) . parse_url($location, PHP_URL_QUERY),
            $frame->attr('src'),
        );
    }

    public function testUntilTheWorkerRanItSaysTheInvitationIsOnItsWay(): void
    {
        [$team] = $this->invitePlayer2();

        $notice = $this->notice('sending');

        self::assertStringContainsString('alert--info', (string) $notice->attr('class'));
        self::assertSame(sprintf('Sending the invitation to player2 for %s…', $team->name), $notice->filter('.alert__title')->text());
        self::assertSame('This usually takes under a minute. This notice changes once it is sent.', $this->textOf($notice));
        self::assertCount(1, $notice->filter('.spinner.alert__spin[aria-hidden="true"]'));
        self::assertCount(1, $notice->filter('svg.alert__icon--still'));
    }

    public function testAfterTwoMinutesItSaysItTakesLonger(): void
    {
        $this->invitePlayer2();
        static::mockTime('+121 seconds');

        $notice = $this->notice('late');

        self::assertStringContainsString('alert--warning', (string) $notice->attr('class'));
        self::assertSame('The invitation has not gone out yet', $notice->filter('.alert__title')->text());
        self::assertSame('It is taking longer than usual and may still go out. We keep checking; you can also check again yourself.', $this->textOf($notice));
        $button = $notice->filter('button');
        self::assertSame(['Check again', 'button', 'invitation-notice#check'], [$button->filter('.btn__label')->text(), $button->attr('type'), $button->attr('data-action')]);
        // Shown while it checks; the button keeps its name.
        self::assertSame(['Checking…', 'true'], [$button->filter('.btn__busy')->text(), $button->filter('.btn__busy')->attr('aria-hidden')]);
        self::assertNull($button->attr('data-busy'));
    }

    public function testOnceTheWorkerRanItSaysThePlayerWasInvited(): void
    {
        [$team, $player, $captain] = $this->invitePlayer2();
        $this->runTheWorker();

        $notice = $this->notice('sent');

        self::assertStringContainsString('alert--success', (string) $notice->attr('class'));
        self::assertSame(sprintf('player2 was invited to %s', $team->name), $notice->filter('.alert__title')->text());
        self::assertMatchesRegularExpression(
            '/^We sent player2 a private message from you\. The invitation expires on .+; until then your team sees it under Pending invitations\.$/',
            $this->textOf($notice),
        );
        $message = static::getContainer()->get(MessageRepository::class)->findOneBy(['sender' => $captain->id], ['id' => 'DESC']);
        self::assertSame(
            [['private message', sprintf('/messages/%d/show', $message->id)]],
            $notice->filter('a')->each(static fn(Crawler $a): array => [$a->text(), $a->attr('href')]),
        );
        self::assertCount(1, $notice->filter('time[datetime]'));
    }

    public function testATeammatesInvitationIsNamedWithoutAMessage(): void
    {
        // Mirabelle's case in design/daylight: the team had invited them a moment earlier.
        [$team, $player] = $this->invitePlayer2();
        $team = $this->entityManager->find(TeamEntity::class, $team->id);
        $teammate = $this->fixturePersona('player1');
        $teammate->team = $team;
        $team->members->add($teammate);
        $invitation = new TeamInvitationEntity();
        $invitation->team = $team;
        $invitation->invitedUser = $this->entityManager->find(UserEntity::class, $player->id);
        $invitation->inviter = $teammate;
        $this->entityManager->persist($invitation);
        $this->entityManager->flush();
        // Another website notice from the viewer meanwhile is not this invitation's message.
        $other = new MessageEntity();
        $other->subject = 'A notice from the website';
        $other->addressedUsers->add($invitation->invitedUser);
        static::getContainer()->get(MessageService::class)->createMessage($this->fixturePersona('teamleader1'), $other);

        $notice = $this->notice('sent');

        self::assertSame(sprintf('player2 was invited to %s', $team->name), $notice->filter('.alert__title')->text());
        self::assertMatchesRegularExpression(
            '/^player1 invited player2 earlier\. The invitation expires on .+; until then your team sees it under Pending invitations\.$/',
            $this->textOf($notice),
        );
        self::assertCount(0, $notice->filter('a'));
    }

    /** @return iterable<string, array{string, string}> */
    public static function provideRefusals(): iterable
    {
        yield 'the team was deactivated' => ['deactivate', '%s was deactivated, so it cannot invite players.'];
        yield 'the player can no longer log in' => ['disable', 'player2’s account is no longer active.'];
        yield 'the inviter left the team' => ['leave', 'You are no longer on %s.'];
    }

    #[DataProvider('provideRefusals')]
    public function testARefusalSaysWhyAtOnce(string $change, string $reason): void
    {
        [$team, $player, $captain] = $this->invitePlayer2();
        match ($change) {
            'deactivate' => $this->update(TeamEntity::class, $team->id, 'isDeactivated', true),
            'disable' => $this->update(UserEntity::class, $player->id, 'status', UserStatusEnum::LOGIN_DISABLED),
            'leave' => $this->update(UserEntity::class, $captain->id, 'team', null),
            default => self::fail(sprintf('Unknown change "%s".', $change)),
        };

        $notice = $this->notice('refused');

        self::assertStringContainsString('alert--error', (string) $notice->attr('class'));
        self::assertSame('alert', $notice->attr('role'), 'the final answer interrupts');
        self::assertSame('The invitation could not be sent', $notice->filter('.alert__title')->text());
        self::assertSame(sprintf($reason, $team->name), $this->textOf($notice));
    }

    public function testAPlayerWhoJoinedMeanwhileShowsNothing(): void
    {
        [$team, $player] = $this->invitePlayer2();
        $this->update(UserEntity::class, $player->id, 'team', $team->id);

        $this->assertNothingToSay();
    }

    public function testADeclinedInvitationSinceThePressShowsNothing(): void
    {
        [$team] = $this->invitePlayer2();
        $this->runTheWorker();
        $this->entityManager->createQuery('UPDATE ' . TeamInvitationEntity::class . ' i SET i.status = :declined, i.respondedAt = :now WHERE i.team = :team')
            ->setParameter('declined', InvitationStatusEnum::DECLINED)
            ->setParameter('now', new DateTimeImmutable(), Types::DATETIME_UTC_IMMUTABLE)
            ->setParameter('team', $team->id)
            ->execute();

        $this->assertNothingToSay();
    }

    public function testAnInvitationWithdrawnJustBeforeThePressIsNotThisOne(): void
    {
        // Withdrawn, then invited again within a minute, before the worker ran.
        $captain = $this->fixturePersona('teamleader1');
        $player = $this->fixturePersona('player2');
        $team = $this->persistTeam($captain);
        $withdrawn = new TeamInvitationEntity();
        $withdrawn->team = $team;
        $withdrawn->invitedUser = $player;
        $withdrawn->inviter = $captain;
        $withdrawn->status = InvitationStatusEnum::REVOKED;
        $withdrawn->createdAt = new DateTimeImmutable('-40 seconds');
        $withdrawn->respondedAt = new DateTimeImmutable('-30 seconds');
        $this->entityManager->persist($withdrawn);
        $this->entityManager->flush();
        $this->logInAs('teamleader1');
        $this->postInvite($player);

        $this->notice('sending');
    }

    public function testAHintForAnotherTeamOrPlayerShowsNothing(): void
    {
        $src = $this->frameSrc($this->invitePlayer2Page());
        $otherTeam = $this->persistTeam($this->fixturePersona('player1'));

        $this->assertNothingToSay((string) preg_replace('/invited=\d+/', 'invited=' . $otherTeam->id, $src));
        $this->assertNothingToSay((string) preg_replace('~/users/\d+/~', sprintf('/users/%d/', $this->fixturePersona('player1')->id), $src));
    }

    public function testALoggedOutVisitorIsSentToLogIn(): void
    {
        $src = $this->frameSrc($this->invitePlayer2Page());
        $this->client->getCookieJar()->clear();

        $this->client->request('GET', $src);

        self::assertResponseRedirects();
        self::assertStringNotContainsString('invitation-sending', (string) $this->client->getResponse()->getContent());
    }

    public function testAPlayerPageWithAMalformedHintStillShows(): void
    {
        // The page used to ignore its query; only the frame judges the hint.
        [, $player] = $this->invitePlayer2();

        $page = $this->client->request('GET', sprintf('/users/%d/show?at=x&by=0', $player->id));

        self::assertResponseIsSuccessful();
        self::assertCount(0, $page->filter('turbo-frame#invitation-sending'));
    }

    public function testAfterFifteenMinutesTheFrameIsEmpty(): void
    {
        $this->invitePlayer2();
        static::mockTime('+16 minutes');

        $this->assertNothingToSay();
    }

    public function testAnotherViewerGetsAnEmptyFrame(): void
    {
        $src = $this->frameSrc($this->invitePlayer2Page());
        $this->logInAs('player1');

        $this->assertNothingToSay($src);
    }

    public function testAHintChangedByHandShowsNothing(): void
    {
        // Without the signature anyone could ask whether a team invited a player.
        $src = $this->frameSrc($this->invitePlayer2Page());

        $this->assertNothingToSay((string) preg_replace('/at=\d+/', 'at=' . (time() + 3600), $src));
    }

    public function testTheNoticeIsNeverStored(): void
    {
        $this->client->request('GET', $this->frameSrc($this->invitePlayer2Page()));

        self::assertResponseIsSuccessful();
        $headers = $this->client->getResponse()->headers;
        self::assertTrue($headers->hasCacheControlDirective('private'));
        self::assertTrue($headers->hasCacheControlDirective('no-store'), 'every check asks the database again');
    }

    public function testThePlayerPageWithoutTheHintLoadsNoNotice(): void
    {
        [, $player] = $this->invitePlayer2();

        $page = $this->client->request('GET', sprintf('/users/%d/show', $player->id));

        self::assertCount(0, $page->filter('turbo-frame#invitation-sending'));
    }

    public function testATeamNameIsEscaped(): void
    {
        $captain = $this->fixturePersona('teamleader1');
        $team = $this->persistTeam($captain);
        $team->name = '<b>R&D</b>';
        $this->entityManager->flush();
        $this->logInAs('teamleader1');
        $this->postInvite($this->fixturePersona('player2'));

        $notice = $this->notice('sending');

        self::assertSame('Sending the invitation to player2 for <b>R&D</b>…', $notice->filter('.alert__title')->text());
        self::assertCount(0, $notice->filter('b'));
    }

    /** @return array{TeamEntity, UserEntity, UserEntity} team, invited player2, captain (logged in) */
    private function invitePlayer2(): array
    {
        $captain = $this->fixturePersona('teamleader1');
        $player = $this->fixturePersona('player2');
        $team = $this->persistTeam($captain);
        $this->logInAs('teamleader1');
        $this->postInvite($player);

        return [$team, $player, $captain];
    }

    private function invitePlayer2Page(): Crawler
    {
        $this->invitePlayer2();

        return $this->client->followRedirect();
    }

    private function postInvite(UserEntity $player): void
    {
        // "Invite to team" on the player's page leads to the page that asks first.
        $crawler = $this->client->request('GET', sprintf('/users/%d/show', $player->id));
        self::assertResponseIsSuccessful();
        $crawler = $this->client->click($crawler->selectLink('Invite to team')->link());
        self::assertResponseIsSuccessful();
        $this->client->submit($crawler->selectButton('Send invitation')->form());
        self::assertResponseRedirects();
        $this->lastLocation = $this->client->getResponse()->headers->get('Location');
    }

    private function frameSrc(Crawler $page): string
    {
        $src = $page->filter('turbo-frame#invitation-sending')->attr('src');
        self::assertNotNull($src);

        return $src;
    }

    /** The notice the frame loads now, in the given state. */
    private function notice(string $state): Crawler
    {
        $crawler = $this->client->request('GET', $this->frameSrc($this->client->request('GET', (string) $this->lastLocation)));
        self::assertResponseIsSuccessful();
        $root = $crawler->filter('turbo-frame#invitation-sending > [data-state]');
        self::assertCount(1, $root);
        self::assertSame($state, $root->attr('data-state'));
        $notice = $root->filter('.alert');
        self::assertCount(1, $notice);

        return $notice;
    }

    private function assertNothingToSay(?string $src = null): void
    {
        $src ??= $this->frameSrc($this->client->request('GET', (string) $this->lastLocation));
        $crawler = $this->client->request('GET', $src);
        self::assertResponseIsSuccessful();
        $root = $crawler->filter('turbo-frame#invitation-sending > [data-state]');
        self::assertCount(1, $root);
        self::assertSame('none', $root->attr('data-state'), 'final: the page stops checking');
        self::assertSame('', trim($root->html()));
    }

    private function textOf(Crawler $notice): string
    {
        return $notice->filter('.alert__body > p')->eq(1)->text();
    }

    /** Behind the entity manager's back, as the requests in between reset it. */
    private function update(string $entity, int $id, string $field, mixed $value): void
    {
        $this->entityManager->createQuery(sprintf('UPDATE %s e SET e.%s = :value WHERE e.id = :id', $entity, $field))
            ->setParameter('value', $value)
            ->setParameter('id', $id)
            ->execute();
        $this->entityManager->clear();
    }

    private function runTheWorker(): void
    {
        $transport = static::getContainer()->get('messenger.transport.async');
        self::assertInstanceOf(ListableReceiverInterface::class, $transport);
        $invites = array_values(array_filter(
            array_map(static fn(Envelope $envelope): object => $envelope->getMessage(), iterator_to_array($transport->all(), false)),
            static fn(object $message): bool => $message instanceof InviteUserToTeamMessage,
        ));
        self::assertCount(1, $invites);
        static::getContainer()->get(InviteUserToTeamMessageHandler::class)($invites[0]);
    }

    private function persistTeam(UserEntity $captain): TeamEntity
    {
        $team = new TeamEntity($captain);
        $team->name = 'invitation-notice-' . bin2hex(random_bytes(4));
        $captain->team = $team;
        $team->members->add($captain);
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
