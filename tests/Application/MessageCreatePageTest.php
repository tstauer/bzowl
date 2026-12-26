<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\MessageEntity;
use App\Entity\MessageRecipientEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Enum\MessageFolderEnum;
use App\Enum\MessageStatusEnum;
use App\Enum\PermissionEnum;
use App\Enum\UserStatusEnum;
use App\Repository\MessageRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Cancel link on the shared message form template (create.html.twig).
 *
 * The compose and the reply route render the same template; the only
 * difference is the cancel target. Each render context gets its own test so
 * neither branch of the conditional can regress unnoticed (the pre-fix
 * cancel link pointed at the team list instead of the message area).
 */
final class MessageCreatePageTest extends WebTestCase
{
    use RefusedAsAWholeAssertions;

    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        // The browser reboots the kernel (and with it the DBAL connection)
        // between requests by default, which would kill the open transaction;
        // one shared kernel keeps the data written below visible to the
        // client requests and rolled back wholesale on teardown.
        $this->client->disableReboot();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        // Roll back on teardown: the message created here must not pollute the
        // fixture data other tests discover (same pattern as MatchRepositoryTest).
        $this->entityManager->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
    }

    public function testTheHeadOfANewMessage(): void
    {
        $this->logInAsFixturePersona('player1');
        $crawler = $this->client->request('GET', '/messages/create');

        self::assertSame(['Messages', 'New message'], $crawler->filter('nav.breadcrumb li')->each(static fn($li): string => trim($li->text())));
        self::assertSame('New message', trim($crawler->filter('main .page-header h1')->text()));
        self::assertCount(1, $crawler->filter('form[name="message_edit"] > .form-section #message_edit_subject'));
        self::assertCount(1, $crawler->filter('form[name="message_edit"] > .form-actions'));
    }

    public function testCancelOnComposeReturnsToTheInbox(): void
    {
        $this->logInAsFixturePersona('player1');

        $crawler = $this->client->request('GET', '/messages/create');

        self::assertResponseIsSuccessful();
        $cancelLink = $crawler->filter('.form-actions a.btn--quiet');
        self::assertCount(1, $cancelLink);
        self::assertSame('/messages', $cancelLink->attr('href'));
    }

    public function testCancelOnReplyReturnsToTheOriginalMessage(): void
    {
        $userRepository = static::getContainer()->get(UserRepository::class);
        $player = $userRepository->findOneBy(['username' => 'player1']);
        self::assertNotNull($player, 'The test database must contain the fixture persona "player1" (DefaultUsersStory).');
        $player2 = $userRepository->findOneBy(['username' => 'player2']);
        self::assertNotNull($player2, 'The test database must contain the fixture persona "player2" (DefaultUsersStory).');

        $message = $this->persistIncomingMessageFrom($player2, $player);

        $this->logInAsFixturePersona('player1');

        $crawler = $this->client->request('GET', sprintf('/messages/%d/reply', $message->id));

        // Reaching the reply form at all proves the voter wiring: the show
        // page the cancel link targets sits behind the same MESSAGE_VIEW grant
        // that admitted us here, so following the link can never hit a 403.
        self::assertResponseIsSuccessful();
        $cancelLink = $crawler->filter('.form-actions a.btn--quiet');
        self::assertCount(1, $cancelLink);
        self::assertSame(sprintf('/messages/%d/show', $message->id), $cancelLink->attr('href'));
    }

    /**
     * The trail goes back through the folder the message lies in, and names
     * the message "Message": its subject stands right below, under "Replying
     * to", and a long one wrapped on phones.
     */
    #[TestWith([MessageFolderEnum::INBOX, 'Inbox'])]
    #[TestWith([MessageFolderEnum::OUTBOX, 'Sent'])]
    public function testTheTrailOfAReplyGoesThroughTheMessagesFolder(MessageFolderEnum $folder, string $label): void
    {
        $player = $this->fixturePersona('player1');
        $player2 = $this->fixturePersona('player2');
        $message = $folder === MessageFolderEnum::INBOX
            ? $this->persistMessage($player2, [$player], [], $player, $folder)
            : $this->persistMessage($player, [$player2], [], $player, $folder);
        $this->logInAsFixturePersona('player1');

        $crawler = $this->client->request('GET', sprintf('/messages/%d/reply', $message->id));

        self::assertResponseIsSuccessful();
        $links = $crawler->filter('nav.breadcrumb a');
        self::assertSame(['Messages', $label, 'Message'], $links->extract(['_text']));
        self::assertSame(
            ['/messages', '/messages/folder/' . $folder->value, sprintf('/messages/%d/show', $message->id)],
            $links->extract(['href']),
        );
        self::assertSame('Reply', $crawler->filter('nav.breadcrumb [aria-current="page"]')->text());
    }

    /**
     * The pickers load suggestions while typing: the page itself must not
     * carry every player and team of the league any more.
     */
    public function testComposeFormCarriesNoFullPlayerOrTeamList(): void
    {
        $this->logInAsFixturePersona('player1');

        $crawler = $this->client->request('GET', '/messages/create');

        self::assertResponseIsSuccessful();
        $select = $crawler->filter('select[name="message_edit[recipients][]"]');
        self::assertSame('recipient', $select->attr('data-picker'));
        self::assertCount(0, $select->filter('option'));
    }

    public function testUserParameterStartsTheFormWithThatPlayer(): void
    {
        $player2 = $this->fixturePersona('player2');
        $this->logInAsFixturePersona('player1');

        $crawler = $this->client->request('GET', sprintf('/messages/create?user=%d', $player2->id));

        self::assertResponseIsSuccessful();
        $chosen = $crawler->filter('select[name="message_edit[recipients][]"] option[selected]');
        self::assertCount(1, $chosen);
        self::assertSame('player2', $chosen->text());
        self::assertSame(sprintf('player:%d', $player2->id), $chosen->attr('value'));
    }

    public function testTeamParameterStartsTheFormWithThatTeam(): void
    {
        $team = $this->persistTeam(false);
        $this->logInAsFixturePersona('player1');

        $crawler = $this->client->request('GET', sprintf('/messages/create?team=%d', $team->id));

        self::assertResponseIsSuccessful();
        $chosen = $crawler->filter('select[name="message_edit[recipients][]"] option[selected]');
        self::assertCount(1, $chosen);
        self::assertSame($team->name, $chosen->text());
        self::assertSame(sprintf('team:%d', $team->id), $chosen->attr('value'));
    }

    /**
     * A link to an inactive player, a deactivated team, or an id that does not
     * exist simply opens an empty form.
     */
    public function testInvalidPrefillParametersAreIgnored(): void
    {
        $gone = new UserEntity();
        $gone->username = 'message-create-gone-' . bin2hex(random_bytes(4));
        $gone->status = UserStatusEnum::DELETED;
        $this->entityManager->persist($gone);
        $this->entityManager->flush();
        $team = $this->persistTeam(true);
        $this->logInAsFixturePersona('player1');

        foreach ([
            sprintf('/messages/create?user=%d&team=%d', $gone->id, $team->id),
            '/messages/create?user=999999999&team=999999999',
            '/messages/create?user=abc&team=',
        ] as $url) {
            $crawler = $this->client->request('GET', $url);

            self::assertResponseIsSuccessful();
            self::assertCount(0, $crawler->filter('select[data-picker] option'), $url);
        }
    }

    public function testMessageWithoutRecipientsIsRejected(): void
    {
        $this->logInAsFixturePersona('player1');
        $crawler = $this->client->request('GET', '/messages/create');

        $this->client->submit($crawler->filter('form.compose')->form(), [
            'message_edit[subject]' => 'Nobody will read this',
            'message_edit[content]' => 'No recipients.',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.form-error', 'Add at least one player or team.');
        self::assertNull(static::getContainer()->get(MessageRepository::class)->findOneBy(['subject' => 'Nobody will read this']));
    }

    /**
     * A forged value (a deactivated team, an unknown kind) is not a valid
     * choice: the form is rejected, nothing is sent.
     */
    public function testRecipientsThatCannotBeChosenAreRejected(): void
    {
        $team = $this->persistTeam(true);
        $this->logInAsFixturePersona('player1');
        $crawler = $this->client->request('GET', '/messages/create');

        foreach ([sprintf('team:%d', $team->id), 'admin:1', '1'] as $forged) {
            $values = $crawler->filter('form.compose')->form()->getPhpValues();
            $values['message_edit']['subject'] = 'Forged recipient';
            $values['message_edit']['content'] = 'Should not be sent.';
            $values['message_edit']['recipients'] = [$forged];
            $this->client->request('POST', '/messages/create', $values);

            self::assertResponseStatusCodeSame(422, $forged);
            self::assertSelectorTextContains('.form-error', 'Choose each recipient from the suggestions.');
        }
        self::assertNull(static::getContainer()->get(MessageRepository::class)->findOneBy(['subject' => 'Forged recipient']));
    }

    /**
     * Browsers stop an empty subject or text, but not every client does (an
     * old browser, a script). The form refuses it at the field and says what
     * to do, instead of an error page.
     */
    #[DataProvider('provideEmptyFields')]
    public function testMessageWithAnEmptyFieldIsRejectedAtThatField(string $field, ?string $value, string $error): void
    {
        $player2 = $this->fixturePersona('player2');
        $this->logInAsFixturePersona('player1');
        $crawler = $this->client->request('GET', '/messages/create');

        $values = $crawler->filter('form.compose')->form()->getPhpValues();
        $values['message_edit']['subject'] = 'Empty field test';
        $values['message_edit']['content'] = 'Empty field test.';
        $values['message_edit']['recipients'] = [sprintf('player:%d', $player2->id)];
        if ($value === null) {
            unset($values['message_edit'][$field]);
        } else {
            $values['message_edit'][$field] = $value;
        }
        $this->client->request('POST', '/messages/create', $values);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([$error], $this->errorsAt($field));
        $messages = static::getContainer()->get(MessageRepository::class);
        self::assertNull($messages->findOneBy(['subject' => 'Empty field test']));
        self::assertNull($messages->findOneBy(['content' => 'Empty field test.']));
    }

    public static function provideEmptyFields(): iterable
    {
        yield 'empty subject' => ['subject', '', 'Enter a subject.'];
        yield 'subject of spaces' => ['subject', '   ', 'Enter a subject.'];
        yield 'no subject sent' => ['subject', null, 'Enter a subject.'];
        yield 'empty text' => ['content', '', 'Write your message.'];
        yield 'text of spaces' => ['content', "  \n ", 'Write your message.'];
        yield 'no text sent' => ['content', null, 'Write your message.'];
    }

    public function testReplyWithAnEmptySubjectIsRejectedAtThatField(): void
    {
        $player = $this->fixturePersona('player1');
        $player2 = $this->fixturePersona('player2');
        $message = $this->persistIncomingMessageFrom($player2, $player);
        $this->logInAsFixturePersona('player1');
        $crawler = $this->client->request('GET', sprintf('/messages/%d/reply', $message->id));

        $this->client->submit($crawler->filter('form.compose')->form(), [
            'message_edit[subject]' => '',
            'message_edit[content]' => 'A reply without a subject.',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['Enter a subject.'], $this->errorsAt('subject'));
        self::assertNull(static::getContainer()->get(MessageRepository::class)->findOneBy(['content' => 'A reply without a subject.']));
    }

    /**
     * A message to a player who cannot log in would be accepted and answered
     * by nobody. The sender is told when sending, not left waiting.
     */
    #[DataProvider('provideStatusesThatCannotBeWrittenTo')]
    public function testPlayerWhoIsNotActiveIsRejectedAsARecipient(UserStatusEnum $status): void
    {
        $inactive = $this->persistPlayer('message-not-active-' . bin2hex(random_bytes(4)), $status);
        $this->logInAsFixturePersona('player1');
        $crawler = $this->client->request('GET', '/messages/create');

        $values = $crawler->filter('form.compose')->form()->getPhpValues();
        $values['message_edit']['subject'] = 'To a player who is not active';
        $values['message_edit']['content'] = 'Should not be sent.';
        $values['message_edit']['recipients'] = [sprintf('player:%d', $inactive->id)];
        $this->client->request('POST', '/messages/create', $values);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.form-error', 'Choose each recipient from the suggestions.');
        self::assertNull(static::getContainer()->get(MessageRepository::class)->findOneBy(['subject' => 'To a player who is not active']));
    }

    public static function provideStatusesThatCannotBeWrittenTo(): iterable
    {
        yield 'login disabled' => [UserStatusEnum::LOGIN_DISABLED];
        yield 'deleted' => [UserStatusEnum::DELETED];
    }

    /**
     * Writing to oneself would reach nobody (the sender keeps only the Sent
     * copy), so the viewer is never a recipient: not from a link, not in a
     * reply, not as a submitted value.
     */
    public function testUserParameterForTheViewerIsIgnored(): void
    {
        $player = $this->fixturePersona('player1');
        $this->logInAsFixturePersona('player1');

        $crawler = $this->client->request('GET', sprintf('/messages/create?user=%d', $player->id));

        self::assertResponseIsSuccessful();
        self::assertSame([], $this->chosenRecipients($crawler));
    }

    public function testViewerCannotBeARecipient(): void
    {
        $player = $this->fixturePersona('player1');
        $this->logInAsFixturePersona('player1');

        $this->postRecipients('To myself', [sprintf('player:%d', $player->id)]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.form-error', 'Choose each recipient from the suggestions.');
        self::assertNull(static::getContainer()->get(MessageRepository::class)->findOneBy(['subject' => 'To myself']));
    }

    /** "Reply" is for the sender alone (the user, 2026-12-12). */
    public function testReplyGoesToTheSenderOnly(): void
    {
        $player = $this->fixturePersona('player1');
        $player2 = $this->fixturePersona('player2');
        $message = $this->persistMessage($player2, [$player, $this->fixturePersona('admin1')], [$this->persistTeam(false)], $player, MessageFolderEnum::INBOX);
        $this->logInAsFixturePersona('player1');

        $crawler = $this->client->request('GET', sprintf('/messages/%d/reply', $message->id));

        self::assertResponseIsSuccessful();
        self::assertSame([sprintf('player:%d', $player2->id)], $this->chosenRecipients($crawler));
    }

    /**
     * Everyone in a conversation has a copy, the sender a Sent one. On the old
     * website a player could leave a conversation; they have none of its
     * messages here, and an answer must not bring them back in.
     */
    #[TestWith(['reply'])]
    #[TestWith(['reply-all'])]
    public function testAReplyDoesNotReachSomeoneWhoLeft(string $kind): void
    {
        $player = $this->fixturePersona('player1');
        $admin = $this->fixturePersona('admin1');
        $message = $this->persistMessage($this->fixturePersona('player2'), [$player, $admin], [], $player, MessageFolderEnum::INBOX, senderLeft: true);
        $this->logInAsFixturePersona('player1');

        $crawler = $this->client->request('GET', sprintf('/messages/%d/%s', $message->id, $kind));

        self::assertResponseIsSuccessful();
        self::assertSame($kind === 'reply' ? [] : [sprintf('player:%d', $admin->id)], $this->chosenRecipients($crawler));
    }

    /** Deleting the Sent copy is tidying up, not leaving. */
    public function testAReplyReachesASenderWhoDeletedTheirCopy(): void
    {
        $player = $this->fixturePersona('player1');
        $player2 = $this->fixturePersona('player2');
        $message = $this->persistMessage($player2, [$player], [], $player, MessageFolderEnum::INBOX);
        foreach ($message->recipients as $copy) {
            $copy->isDeleted = $copy->user === $player2;
        }
        $this->entityManager->flush();
        $this->logInAsFixturePersona('player1');

        $crawler = $this->client->request('GET', sprintf('/messages/%d/reply', $message->id));

        self::assertSame([sprintf('player:%d', $player2->id)], $this->chosenRecipients($crawler));
    }

    public function testReplyToAllOpenedAndSentReachesEveryone(): void
    {
        $player = $this->fixturePersona('player1');
        $player2 = $this->fixturePersona('player2');
        $admin = $this->fixturePersona('admin1');
        $message = $this->persistMessage($player2, [$player, $admin], [], $player, MessageFolderEnum::INBOX);
        $this->logInAsFixturePersona('player1');

        $form = $this->client->request('GET', sprintf('/messages/%d/reply-all', $message->id))->filter('form[name="message_edit"]')->form();
        $form['message_edit[content]'] = 'To all of you.';
        $this->client->submit($form);

        self::assertResponseRedirects();
        $sent = static::getContainer()->get(MessageRepository::class)->findOneBy(['content' => 'To all of you.']);
        self::assertNotNull($sent);
        self::assertSame($message->id, $sent->parent?->id);
        $names = $sent->addressedUsers->map(static fn(UserEntity $user): string => (string) $user->username)->getValues();
        sort($names);
        self::assertSame(['admin1', 'player2'], $names);
    }

    public function testReplyToAllOnAMessageFromTheLeagueIsNotFound(): void
    {
        $player = $this->fixturePersona('player1');
        $message = $this->persistMessage($player, [$player], [], $player, MessageFolderEnum::INBOX);
        $message->sender = null;
        $this->entityManager->flush();
        $this->logInAsFixturePersona('player1');

        $this->client->request('GET', sprintf('/messages/%d/reply-all', $message->id));

        self::assertResponseStatusCodeSame(404);
    }

    public function testReplyToAllIsForTheMessagesOwnReadersOnly(): void
    {
        $player2 = $this->fixturePersona('player2');
        $message = $this->persistMessage($player2, [$this->fixturePersona('admin1')], [], $this->fixturePersona('admin1'), MessageFolderEnum::INBOX);
        $this->logInAsFixturePersona('player1');

        $this->client->request('GET', sprintf('/messages/%d/reply-all', $message->id));

        self::assertResponseStatusCodeSame(403);
    }

    public function testReplyToAllOnAnIncomingMessageLeavesOutTheViewer(): void
    {
        $player = $this->fixturePersona('player1');
        $player2 = $this->fixturePersona('player2');
        $admin = $this->fixturePersona('admin1');
        $message = $this->persistMessage($player2, [$player, $admin], [], $player, MessageFolderEnum::INBOX);
        $this->logInAsFixturePersona('player1');

        $crawler = $this->client->request('GET', sprintf('/messages/%d/reply-all', $message->id));

        self::assertResponseIsSuccessful();
        $expected = [sprintf('player:%d', $admin->id), sprintf('player:%d', $player2->id)];
        sort($expected);
        self::assertSame($expected, $this->chosenRecipients($crawler));
    }

    public function testReplyToOwnSentMessageLeavesOutTheViewer(): void
    {
        $player = $this->fixturePersona('player1');
        $player2 = $this->fixturePersona('player2');
        $message = $this->persistMessage($player, [$player2], [], $player, MessageFolderEnum::OUTBOX);
        $this->logInAsFixturePersona('player1');

        $crawler = $this->client->request('GET', sprintf('/messages/%d/reply', $message->id));

        self::assertResponseIsSuccessful();
        self::assertSame([sprintf('player:%d', $player2->id)], $this->chosenRecipients($crawler));
    }

    /**
     * A reply only starts with recipients that can still be chosen: a team
     * that was deactivated or has no members any more is left out, so the
     * form does not open with an error.
     */
    public function testReplyToAllLeavesOutTeamsThatCannotBeChosenAnyMore(): void
    {
        $player = $this->fixturePersona('player1');
        $player2 = $this->fixturePersona('player2');
        $alive = $this->persistTeam(false);
        $deactivated = $this->persistTeam(true);
        $empty = $this->persistTeam(false, 0);
        $message = $this->persistMessage($player2, [$player], [$alive, $deactivated, $empty], $player, MessageFolderEnum::INBOX);
        $this->logInAsFixturePersona('player1');

        $crawler = $this->client->request('GET', sprintf('/messages/%d/reply-all', $message->id));

        self::assertResponseIsSuccessful();
        $expected = [sprintf('player:%d', $player2->id), sprintf('team:%d', $alive->id)];
        sort($expected);
        self::assertSame($expected, $this->chosenRecipients($crawler));
    }

    /**
     * A team without members would reach nobody: it is neither offered nor
     * accepted.
     */
    public function testTeamWithoutMembersCannotBeARecipient(): void
    {
        $empty = $this->persistTeam(false, 0);
        $this->logInAsFixturePersona('player1');

        $crawler = $this->client->request('GET', sprintf('/messages/create?team=%d', $empty->id));
        self::assertSame([], $this->chosenRecipients($crawler));

        $this->postRecipients('To an empty team', [sprintf('team:%d', $empty->id)]);
        self::assertResponseStatusCodeSame(422);
        self::assertNull(static::getContainer()->get(MessageRepository::class)->findOneBy(['subject' => 'To an empty team']));

        $crawler = $this->client->request('GET', sprintf('/teams/%d/show', $empty->id));
        self::assertCount(0, $crawler->filter('.page-actions a[href^="/messages/create"]'));
    }

    public function testMessageToAPlayerAndATeamIsSent(): void
    {
        $player2 = $this->fixturePersona('player2');
        $team = $this->persistTeam(false);
        $this->logInAsFixturePersona('player1');
        $crawler = $this->client->request('GET', '/messages/create');

        // The picker posts the chosen entries like a plain multi-select would.
        $values = $crawler->filter('form.compose')->form()->getPhpValues();
        $values['message_edit']['subject'] = 'Picker round trip';
        $values['message_edit']['content'] = 'To a player and a team.';
        $values['message_edit']['recipients'] = [sprintf('player:%d', $player2->id), sprintf('team:%d', $team->id)];
        $this->client->request('POST', '/messages/create', $values);

        $message = static::getContainer()->get(MessageRepository::class)->findOneBy(['subject' => 'Picker round trip']);
        self::assertNotNull($message);
        self::assertResponseRedirects(sprintf('/messages/%d/show', $message->id));
        self::assertSame(['player2'], $message->addressedUsers->map(static fn(UserEntity $user) => $user->username)->getValues());
        self::assertSame([$team->name], $message->addressedTeams->map(static fn(TeamEntity $addressed) => $addressed->name)->getValues());
    }

    /**
     * The same form sent twice (a double click, a retry after a lost answer)
     * delivers the message once: every recipient would get it twice otherwise.
     */
    public function testSendingTheSameMessageTwiceDeliversItOnce(): void
    {
        $player2 = $this->fixturePersona('player2');
        $this->logInAsFixturePersona('player1');
        $values = $this->composedMessage('Sent once', [sprintf('player:%d', $player2->id)]);

        $this->client->request('POST', '/messages/create', $values);
        $message = $this->sentMessage('Sent once');
        $this->client->request('POST', '/messages/create', $values);

        self::assertResponseRedirects(sprintf('/messages/%d/show', $message->id));
        self::assertSame(1, $this->countMessages('Sent once'));
        self::assertSame(1, (int) $this->entityManager->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM bzowl_message_recipient r JOIN bzowl_message m ON m.id = r.message_id WHERE m.subject = ? AND r.user_id = ?',
            ['Sent once', $player2->id],
        ));
    }

    /**
     * A page restored with Back still holds the key it was sent with. With a
     * new text it is no repeat: that message is sent, once.
     */
    public function testTheSameFormWithANewTextSendsTheNewMessage(): void
    {
        $player2 = $this->fixturePersona('player2');
        $this->logInAsFixturePersona('player1');
        $values = $this->composedMessage('Sent, then changed', [sprintf('player:%d', $player2->id)]);
        $this->client->request('POST', '/messages/create', $values);

        $values['message_edit']['content'] = 'A second thought.';
        $this->client->request('POST', '/messages/create', $values);
        $changed = static::getContainer()->get(MessageRepository::class)->findOneBy(['content' => 'A second thought.']);
        $this->client->request('POST', '/messages/create', $values);

        self::assertNotNull($changed);
        self::assertResponseRedirects(sprintf('/messages/%d/show', $changed->id));
        self::assertSame(2, $this->countMessages('Sent, then changed'));
    }

    public function testEachNewMessageFormSendsItsOwnMessage(): void
    {
        $player2 = $this->fixturePersona('player2');
        $this->logInAsFixturePersona('player1');
        $one = $this->composedMessage('Sent twice on purpose', [sprintf('player:%d', $player2->id)]);
        $two = $this->composedMessage('Sent twice on purpose', [sprintf('player:%d', $player2->id)]);

        $this->client->request('POST', '/messages/create', $one);
        $this->client->request('POST', '/messages/create', $two);

        self::assertSame(2, $this->countMessages('Sent twice on purpose'));
    }

    /**
     * A new message or a reply refused as a whole says so at its top
     * (Daylight "Refused as a whole"), and keeps what was typed.
     */
    public function testAMalformedKeySaysAtTheTopThatNothingWasSent(): void
    {
        $player2 = $this->fixturePersona('player2');
        $this->logInAsFixturePersona('player1');
        $values = $this->composedMessage('Refused at first', [sprintf('player:%d', $player2->id)]);
        $values['message_edit']['submissionKey'] = 'zz';

        $crawler = $this->client->request('POST', '/messages/create', $values);

        self::assertResponseStatusCodeSame(422);
        self::assertRefusedAsAWhole($crawler, 'message_edit');
        self::assertSame('Refused at first', $crawler->filter('#message_edit_subject')->attr('value'));
        self::assertSame(0, $this->countMessages('Refused at first'));
    }

    public function testAMalformedKeyOnAReplySaysAtTheTopThatNothingWasSent(): void
    {
        $player = $this->fixturePersona('player1');
        $original = $this->persistIncomingMessageFrom($this->fixturePersona('player2'), $player);
        $this->logInAsFixturePersona('player1');
        $url = sprintf('/messages/%d/reply', $original->id);
        $values = $this->client->request('GET', $url)->filter('form.compose')->form()->getPhpValues();
        $values['message_edit']['content'] = 'Typed before the refusal.';
        unset($values['message_edit']['submissionKey']);

        $crawler = $this->client->request('POST', $url, $values);

        self::assertResponseStatusCodeSame(422);
        self::assertRefusedAsAWhole($crawler, 'message_edit');
        self::assertSame('Typed before the refusal.', $crawler->filter('#message_edit_content')->text());
    }

    public function testSendingTheSameReplyTwiceDeliversItOnce(): void
    {
        $player = $this->fixturePersona('player1');
        $player2 = $this->fixturePersona('player2');
        $original = $this->persistIncomingMessageFrom($player2, $player);
        $this->logInAsFixturePersona('player1');
        $form = $this->client->request('GET', sprintf('/messages/%d/reply', $original->id))->filter('form.compose')->form();
        $form['message_edit[content]'] = 'Replied once.';

        $this->client->submit($form);
        $reply = static::getContainer()->get(MessageRepository::class)->findOneBy(['content' => 'Replied once.']);
        self::assertNotNull($reply);
        $this->client->submit($form);

        self::assertResponseRedirects(sprintf('/messages/%d/show', $reply->id));
        self::assertSame(1, (int) $this->entityManager->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM bzowl_message WHERE content = ?',
            ['Replied once.'],
        ));
    }

    /**
     * Two requests with the same form at the same moment both look before
     * either has stored. The database keeps one; the other leads to it.
     */
    public function testTheSameMessageSentAtTheSameMomentLeadsToTheOneTheOtherRequestSent(): void
    {
        $player = $this->fixturePersona('player1');
        $player2 = $this->fixturePersona('player2');
        $this->logInAsFixturePersona('player1');
        $values = $this->composedMessage('Sent at the same moment', [sprintf('player:%d', $player2->id)]);
        $other = OtherRequestStoresFirst::before($this->entityManager, MessageEntity::class, 'bzowl_message', [
            'sender_id' => $player->id,
            'subject' => 'Sent at the same moment',
            'content' => 'Sent by the other request.',
            'sent_at' => '2027-02-01 12:00:00',
        ]);

        $this->client->request('POST', '/messages/create', $values);

        self::assertNotNull($other->id, 'The other request must have stored its message.');
        self::assertResponseRedirects(sprintf('/messages/%d/show', $other->id));
        self::assertSame(1, $this->countMessages('Sent at the same moment'));
    }

    /**
     * Symfony marks the pages of logged-in users private already; this guards
     * the HTTP caching planned for later.
     */
    public function testTheMessageFormsAreNotForSharedCaches(): void
    {
        $player = $this->fixturePersona('player1');
        $original = $this->persistIncomingMessageFrom($this->fixturePersona('player2'), $player);
        $this->logInAsFixturePersona('player1');

        foreach (['/messages/create', sprintf('/messages/%d/reply', $original->id)] as $url) {
            $this->client->request('GET', $url);

            self::assertResponseIsSuccessful();
            self::assertTrue($this->client->getResponse()->headers->hasCacheControlDirective('private'), $url);
        }
    }

    /**
     * "Send message" on a profile and "Message the team" on a team page lead
     * to the form with the recipient chosen; not on one's own profile.
     */
    public function testProfileAndTeamPagesLinkToTheForm(): void
    {
        $player = $this->fixturePersona('player1');
        $player2 = $this->fixturePersona('player2');
        $team = $this->persistTeam(false);
        $this->logInAsFixturePersona('player1');

        $crawler = $this->client->request('GET', sprintf('/users/%d/show', $player2->id));
        self::assertCount(1, $crawler->filter(sprintf('.page-actions a[href="/messages/create?user=%d"]', $player2->id)));

        $crawler = $this->client->request('GET', sprintf('/users/%d/show', $player->id));
        self::assertCount(0, $crawler->filter('.page-actions a[href^="/messages/create"]'));

        // The team page's actions load in a lazy frame (TeamController::actions).
        $crawler = $this->client->request('GET', sprintf('/teams/%d/actions', $team->id));
        self::assertCount(1, $crawler->filter(sprintf('.page-actions a[href="/messages/create?team=%d"]', $team->id)));
    }

    /**
     * Profiles are public, but writing a message needs an account. A visitor
     * who is not logged in is not offered "Send message": the button would
     * only send them to the login.
     */
    public function testVisitorWhoIsNotLoggedInIsNotOfferedToSendAMessage(): void
    {
        $player2 = $this->fixturePersona('player2');

        $crawler = $this->client->request('GET', sprintf('/users/%d/show', $player2->id));

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter($this->sendMessageLink($player2)));
    }

    /**
     * A player who can no longer log in (deleted, or login disabled) would
     * never read the message, and the form does not accept them as a
     * recipient. Their profile offers no "Send message" that would only open
     * an empty form.
     */
    public function testInactivePlayerCannotBeMessagedFromTheirProfile(): void
    {
        $deleted = $this->persistPlayer('message-target-deleted-' . bin2hex(random_bytes(4)), UserStatusEnum::DELETED);
        $disabled = $this->persistPlayer('message-target-disabled-' . bin2hex(random_bytes(4)), UserStatusEnum::LOGIN_DISABLED);
        $this->logInAsFixturePersona('player1');

        foreach ([$deleted, $disabled] as $inactive) {
            $crawler = $this->client->request('GET', sprintf('/users/%d/show', $inactive->id));

            self::assertResponseIsSuccessful();
            self::assertCount(0, $crawler->filter($this->sendMessageLink($inactive)), sprintf('Profile of %s', $inactive->username));
        }
    }

    /**
     * Writing messages is a permission of its own. A logged-in player without
     * it is not offered a form that would turn them away.
     */
    public function testPlayerWhoMayNotWriteMessagesIsNotOfferedToSendOne(): void
    {
        $player2 = $this->fixturePersona('player2');
        // The persona's pinned permissions leave messaging out
        // (DefaultUsersStory); the test means nothing if that changes.
        self::assertFalse(
            $this->fixturePersona('teamleader1')->hasPermission(PermissionEnum::MESSAGE_CREATE->value),
            'The fixture persona "teamleader1" must not be allowed to write messages.',
        );
        $this->logInAsFixturePersona('teamleader1');

        $crawler = $this->client->request('GET', sprintf('/users/%d/show', $player2->id));

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter($this->sendMessageLink($player2)));
    }

    /**
     * A message to oneself would reach nobody, so an admin is not offered
     * "Send message" on their own profile either, although they may do
     * everything else there. (The same for a player is part of
     * testProfileAndTeamPagesLinkToTheForm.)
     */
    public function testAdminIsNotOfferedToWriteToThemselves(): void
    {
        $admin = $this->fixturePersona('admin1');
        $this->logInAsFixturePersona('admin1');

        $crawler = $this->client->request('GET', sprintf('/users/%d/show', $admin->id));

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter($this->sendMessageLink($admin)));
    }

    /**
     * Most people who open someone else's profile want to write to them, so
     * "Send message" is the main button there. An admin usually comes to
     * edit the profile: "Edit" is the main button, and "Send message" comes
     * second.
     */
    public function testSendMessageIsTheMainActionUnlessTheViewerCanEdit(): void
    {
        $player2 = $this->fixturePersona('player2');
        // "Invite to team" never takes the main place: it follows "Send message".
        foreach (['player1', 'admin1'] as $username) {
            self::assertNull($this->fixturePersona($username)->team, sprintf('The fixture persona "%s" must not be in a team.', $username));
        }
        $link = '.page-actions ' . $this->sendMessageLink($player2);

        $this->logInAsFixturePersona('player1');
        $crawler = $this->client->request('GET', sprintf('/users/%d/show', $player2->id));
        self::assertCount(1, $crawler->filter($link . '.btn--primary'));

        $this->logInAsFixturePersona('admin1');
        $crawler = $this->client->request('GET', sprintf('/users/%d/show', $player2->id));
        self::assertCount(1, $crawler->filter(sprintf('.page-actions a[href="/users/%d/edit"].btn--primary', $player2->id)));
        self::assertCount(1, $crawler->filter($link . '.btn--secondary'));
    }

    /**
     * The profile's "Send message" for this player, wherever it is on the
     * page; other links to the form (for example a general "New message")
     * do not count.
     */
    private function sendMessageLink(UserEntity $player): string
    {
        return sprintf('a[href="/messages/create?user=%d"]', $player->id);
    }

    /**
     * Deterministic login through the test-only route (TestLoginAuthenticator):
     * unknown personas fail visibly instead of being created implicitly.
     */
    private function logInAsFixturePersona(string $username): void
    {
        $this->client->request('GET', '/login/test/' . $username);
        self::assertResponseRedirects('/');
        $this->client->followRedirect();
    }

    /**
     * Persists a single-recipient message directly (MessageService is bypassed
     * in tests); the inbox row is what the MessageVoter recipient check — and
     * therefore the reply route — relies on.
     */
    private function persistIncomingMessageFrom(UserEntity $sender, UserEntity $recipient): MessageEntity
    {
        $message = new MessageEntity();
        $message->sender = $sender;
        $message->subject = 'Cancel link page test';
        $message->content = 'Original message the reply form is opened from.';
        $message->addressedUsers->add($recipient);

        $inboxCopy = new MessageRecipientEntity();
        $inboxCopy->user = $recipient;
        $inboxCopy->folder = MessageFolderEnum::INBOX;
        $inboxCopy->status = MessageStatusEnum::READ;
        $message->addRecipient($inboxCopy);
        $message->addRecipient($this->sentCopy($sender));

        $this->entityManager->persist($message);
        $this->entityManager->flush();

        return $message;
    }

    private function sentCopy(UserEntity $sender): MessageRecipientEntity
    {
        $copy = new MessageRecipientEntity();
        $copy->user = $sender;
        $copy->folder = MessageFolderEnum::OUTBOX;
        $copy->status = MessageStatusEnum::READ;

        return $copy;
    }

    private function fixturePersona(string $username): UserEntity
    {
        $user = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => $username]);
        self::assertNotNull($user, sprintf('The test database must contain the fixture persona "%s" (DefaultUsersStory).', $username));

        return $user;
    }

    private function persistTeam(bool $deactivated, int $members = 1): TeamEntity
    {
        // A player owns at most one team, so every test team gets its own owner.
        $team = new TeamEntity($this->persistPlayer('message-create-owner-' . bin2hex(random_bytes(4))));
        $team->name = 'message-create-team-' . bin2hex(random_bytes(4));
        $team->isDeactivated = $deactivated;
        $this->entityManager->persist($team);
        for ($i = 0; $i < $members; ++$i) {
            $member = $this->persistPlayer('message-create-member-' . bin2hex(random_bytes(4)));
            $member->team = $team;
            $team->members->add($member);
        }
        $this->entityManager->flush();

        return $team;
    }

    private function persistPlayer(string $username, UserStatusEnum $status = UserStatusEnum::ACTIVE): UserEntity
    {
        $player = new UserEntity();
        $player->username = $username;
        $player->status = $status;
        $this->entityManager->persist($player);
        $this->entityManager->flush();

        return $player;
    }

    /**
     * Persists a message as it would be after sending, with one copy for
     * $holder in $folder (the copy the reply route checks) and the sender's.
     *
     * @param list<UserEntity> $to
     * @param list<TeamEntity> $teams
     */
    private function persistMessage(UserEntity $sender, array $to, array $teams, UserEntity $holder, MessageFolderEnum $folder, bool $senderLeft = false): MessageEntity
    {
        $message = new MessageEntity();
        $message->sender = $sender;
        $message->subject = 'Reply recipients test';
        $message->content = 'Original message.';
        foreach ($to as $user) {
            $message->addressedUsers->add($user);
        }
        foreach ($teams as $team) {
            $message->addressedTeams->add($team);
        }

        $copy = new MessageRecipientEntity();
        $copy->user = $holder;
        $copy->folder = $folder;
        $copy->status = MessageStatusEnum::READ;
        $message->addRecipient($copy);
        if ($holder !== $sender && !$senderLeft) {
            $message->addRecipient($this->sentCopy($sender));
        }

        $this->entityManager->persist($message);
        $this->entityManager->flush();

        return $message;
    }

    /**
     * @return list<string>
     */
    private function chosenRecipients(\Symfony\Component\DomCrawler\Crawler $crawler): array
    {
        $values = $crawler->filter('select[name="message_edit[recipients][]"] option[selected]')->each(
            static fn(\Symfony\Component\DomCrawler\Crawler $option): string => (string) $option->attr('value'),
        );
        sort($values);

        return $values;
    }

    /**
     * The errors shown in the same row as the field, so a message about the
     * subject cannot pass for one about the text.
     *
     * @return list<string>
     */
    private function errorsAt(string $field): array
    {
        $row = sprintf('//div[contains(concat(" ", normalize-space(@class), " "), " form-group ")][.//*[@id="message_edit_%s"]]', $field);

        return $this->client->getCrawler()
            ->filterXPath($row . '//*[contains(concat(" ", normalize-space(@class), " "), " form-error ")]')
            ->each(static fn(\Symfony\Component\DomCrawler\Crawler $error): string => trim($error->text()));
    }

    /**
     * The values of a new message form, filled in and ready to post.
     *
     * @param list<string> $recipients
     *
     * @return array<string, mixed>
     */
    private function composedMessage(string $subject, array $recipients): array
    {
        $values = $this->client->request('GET', '/messages/create')->filter('form.compose')->form()->getPhpValues();
        $values['message_edit']['subject'] = $subject;
        $values['message_edit']['content'] = 'Sent by this request.';
        $values['message_edit']['recipients'] = $recipients;

        return $values;
    }

    private function sentMessage(string $subject): MessageEntity
    {
        $message = static::getContainer()->get(MessageRepository::class)->findOneBy(['subject' => $subject]);
        self::assertNotNull($message);

        return $message;
    }

    private function countMessages(string $subject): int
    {
        return (int) $this->entityManager->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM bzowl_message WHERE subject = ?',
            [$subject],
        );
    }

    private function postRecipients(string $subject, array $recipients): void
    {
        $crawler = $this->client->request('GET', '/messages/create');
        $values = $crawler->filter('form.compose')->form()->getPhpValues();
        $values['message_edit']['subject'] = $subject;
        $values['message_edit']['content'] = 'Recipient rules test.';
        $values['message_edit']['recipients'] = $recipients;
        $this->client->request('POST', '/messages/create', $values);
    }
}
