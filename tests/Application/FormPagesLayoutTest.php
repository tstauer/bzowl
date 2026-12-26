<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\MatchEntity;
use App\Entity\MessageEntity;
use App\Entity\MessageRecipientEntity;
use App\Entity\NewsEntity;
use App\Entity\ServerEntity;
use App\Entity\TeamEntity;
use App\Entity\TeamInvitationEntity;
use App\Entity\UserEntity;
use App\Enum\MessageFolderEnum;
use App\Repository\UserRepository;
use App\Service\ServerApiTokenService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Every page with one small form looks alike (design/daylight pages team-edit
 * and team-deactivate): the trail, the heading on the page, then the form on
 * one surface, a quiet Cancel leading back to where the page was opened.
 */
final class FormPagesLayoutTest extends WebTestCase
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

    /** @return iterable<string, array{string, string, list<string>, string, string}> */
    public static function pages(): iterable
    {
        // what is shown, path, the trail, the heading, where Cancel leads
        yield 'add news' => ['news', '/news/add', ['News', 'Add news entry'], 'Add news entry', '/news'];
        yield 'edit news' => ['news', '/news/{id}/edit', ['News', '{name}', 'Edit'], 'Edit news entry', '/news/{id}'];
        yield 'delete news' => ['news', '/news/{id}/delete', ['News', '{name}', 'Delete'], 'Delete this news entry?', '/news/{id}'];
        yield 'add server' => ['server', '/servers/add', ['Server Tracker', 'Add server'], 'Add server', '/servers'];
        yield 'edit server' => ['server', '/servers/{id}/edit', ['Server Tracker', 'Edit server'], 'Edit server', '/servers'];
        yield 'delete server' => ['server', '/servers/{id}/delete', ['Server Tracker', 'Delete server'], 'Delete the server {name}?', '/servers'];
        yield 'delete match' => ['match', '/matches/{id}/delete', ['Matches', 'Match #{id}', 'Delete'], 'Delete match #{id}?', '/matches/{id}/show'];
        yield 'delete message' => ['message', '/messages/{id}/delete', ['Messages', 'Inbox', 'Message', 'Delete'], 'Delete message', '/messages/{id}/show'];
        yield 'delete player' => ['player', '/users/{id}/delete', ['Players', '{name}', 'Delete'], 'Delete player', '/users/{id}/show'];
        yield 'delete team' => ['team', '/teams/{id}/delete', ['Teams', '{name}', 'Delete'], 'Delete {name}?', '/teams/{id}/show'];
        yield 'join team' => ['team', '/teams/{id}/join', ['Teams', '{name}', 'Join'], 'Join {name}?', '/teams/{id}/show'];
        yield 'leave team' => ['own team', '/teams/{id}/leave', ['Teams', '{name}', 'Leave'], 'Leave {name}?', '/teams/{id}/show'];
        yield 'remove member' => ['team with a member', '/teams/{id}/members/{member}/remove', ['Teams', '{name}', 'Remove from team'], 'Remove player2 from {name}', '/teams/{id}/show'];
    }

    /** @param list<string> $trail */
    #[DataProvider('pages')]
    public function testThePageLooksLikeTheOthers(string $what, string $path, array $trail, string $heading, string $cancel): void
    {
        $values = $this->persist($what);
        $this->client->request('GET', '/login/test/admin1');

        $crawler = $this->client->request('GET', strtr($path, $values));

        self::assertResponseIsSuccessful();
        $texts = static fn(Crawler $items): array => $items->each(static fn(Crawler $item): string => trim($item->text()));
        self::assertSame(
            array_map(static fn(string $label): string => strtr($label, $values), $trail),
            $texts($crawler->filter('nav.breadcrumb li')),
        );
        self::assertSame([strtr($heading, $values)], $texts($crawler->filter('header.page-header h1')));
        self::assertCount(0, $crawler->filter('.card .card, .card__header h1'), 'no card in a card, no title bar');
        self::assertCount(1, $crawler->filter('.form-section input[type="text"], .confirm .card__body form .form-actions')->first(), 'the form stands on a surface');
        self::assertSame(strtr($cancel, $values), $crawler->filter('.form-actions a.btn--quiet')->attr('href'));
    }

    /** @return iterable<string, array{string, string, list<string>, string, ?string}> */
    public static function effects(): iterable
    {
        yield 'join a team' => ['team', '/teams/{id}/join', [
            'You are on the roster right away, and messages to the team reach you too.',
            'You can be on only one team at a time. To join another, leave this one first.',
        ], 'Join team', null];
        yield 'leave a team open to everyone' => ['own team', '/teams/{id}/leave', [
            'You are no longer on the roster, and messages to the team no longer reach you.',
            'Your matches and ratings stay.',
            'You can join again while the team is open to everyone.',
        ], 'Leave team', null];
        yield 'leave a team that invites' => ['own team by invitation', '/teams/{id}/leave', [
            'You are no longer on the roster, and messages to the team no longer reach you.',
            'Your matches and ratings stay.',
            'To come back, you need an invitation.',
        ], 'Leave team', null];
        // Nobody can join it or write to it any more.
        yield 'leave a deactivated team' => ['own deactivated team', '/teams/{id}/leave', [
            'You can join or found another team.',
            'Your matches and ratings stay.',
        ], 'Leave team', null];
        yield 'delete an empty team' => ['team', '/teams/{id}/delete', [
            'The team disappears from the team list.',
            'The team cannot be restored.',
        ], 'Delete team', 'The team cannot be restored.'];
        yield 'delete a team with a member and an invitation' => ['team with a member and an invitation', '/teams/{id}/delete', [
            'Its one member leaves the team: player2. They can join or found another team.',
            'The team disappears from the team list.',
            'The pending invitation to player1 can no longer be accepted.',
            'The team cannot be restored.',
        ], 'Delete team', 'The team cannot be restored.'];
        yield 'delete a server' => ['server', '/servers/{id}/delete', [
            'The server disappears from the Server Tracker and from “Online now”.',
            'It cannot be restored, only added again.',
        ], 'Delete server', 'It cannot be restored, only added again.'];
        yield 'delete a server that reports matches' => ['server with a token', '/servers/{id}/delete', [
            'The server disappears from the Server Tracker and from “Online now”.',
            'It can no longer report matches to this website.',
            'It cannot be restored, only added again.',
        ], 'Delete server', 'It cannot be restored, only added again.'];
        yield 'delete a news entry' => ['news', '/news/{id}/delete', [
            'The entry disappears for everyone, and links to it stop working.',
            'The entry cannot be restored.',
        ], 'Delete news entry', 'The entry cannot be restored.'];
    }

    /** @param list<string> $effects */
    #[DataProvider('effects')]
    public function testThePageSaysWhatHappens(string $what, string $path, array $effects, string $button, ?string $strong): void
    {
        $values = $this->persist($what);
        $this->client->request('GET', '/login/test/admin1');

        $crawler = $this->client->request('GET', strtr($path, $values));

        self::assertResponseIsSuccessful();
        $box = $crawler->filter('.confirm section[aria-labelledby="what-happens"]');
        self::assertSame('What happens', $box->filter('h2#what-happens')->text());
        self::assertSame($effects, $box->filter('.confirm__list li')->each(static fn(Crawler $item): string => $item->text()));
        self::assertSame($button, $box->filter('form button .btn__label')->text());
        self::assertSame($strong === null ? [] : [$strong], $box->filter('.confirm__list strong')->each(static fn(Crawler $item): string => $item->text()));
        self::assertStringNotContainsString('Are you sure', $crawler->filter('main')->text());
    }

    public function testARefusedNewsTitleLeavesTheTrailAsItWas(): void
    {
        $values = $this->persist('news');
        $this->client->request('GET', '/login/test/admin1');

        $form = $this->client->request('GET', strtr('/news/{id}/edit', $values))->filter('form[name="news_edit"]')->form();
        $form['news_edit[title]'] = str_repeat(' ', 3);
        $crawler = $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertSame($values['{name}'], $crawler->filter('nav.breadcrumb li')->eq(1)->text());
    }

    /**
     * Spaces only pass the browser's "required"; they and a port below zero
     * used to end in a server error.
     *
     * @return iterable<string, array{0: string, 1: string, 2: string, 3: string, 4?: string}>
     */
    public static function refusedValues(): iterable
    {
        yield 'news title' => ['news', '/news/{id}/edit', 'news_edit', 'title'];
        yield 'news text' => ['news', '/news/{id}/edit', 'news_edit', 'rawContent'];
        yield 'server name' => ['server', '/servers/{id}/edit', 'server_edit', 'name'];
        yield 'server owner' => ['server', '/servers/{id}/edit', 'server_edit', 'owner'];
        yield 'server host' => ['server', '/servers/{id}/edit', 'server_edit', 'host'];
        yield 'server port' => ['server', '/servers/{id}/edit', 'server_edit', 'port'];
        yield 'server port below zero' => ['server', '/servers/{id}/edit', 'server_edit', 'port', '-1'];
        yield 'server port too high' => ['server', '/servers/{id}/edit', 'server_edit', 'port', '65536'];
    }

    #[DataProvider('refusedValues')]
    public function testARefusedValueIsNamedAtItsField(string $what, string $path, string $form, string $field, string $value = '  '): void
    {
        $values = $this->persist($what);
        $this->client->request('GET', '/login/test/admin1');

        $page = $this->client->request('GET', strtr($path, $values))->filter(sprintf('form[name="%s"]', $form))->form();
        $page[sprintf('%s[%s]', $form, $field)] = $value;
        $crawler = $this->client->submit($page);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('true', $crawler->filter(sprintf('#%s_%s', $form, $field))->attr('aria-invalid'));
    }

    /** A deactivated team's page answers "not found" to its former members, so the trail does not lead there. */
    public function testLeavingADeactivatedTeamDoesNotLinkItsPage(): void
    {
        $values = $this->persist('own team', deactivated: true);
        $this->client->request('GET', '/login/test/admin1');

        $crawler = $this->client->request('GET', strtr('/teams/{id}/leave', $values));

        self::assertResponseIsSuccessful();
        self::assertSame(['/teams'], $crawler->filter('nav.breadcrumb a')->extract(['href']));
    }

    /** @return array<string, string> */
    private function persist(string $what, bool $deactivated = false): array
    {
        $name = 'form-page-' . bin2hex(random_bytes(6));
        $entity = match ($what) {
            'news' => new NewsEntity(),
            'server', 'server with a token' => new ServerEntity(),
            'match' => new MatchEntity($this->persona('referee1')),
            'message' => new MessageEntity(),
            'player' => new UserEntity(),
            default => new TeamEntity($this->persona(str_starts_with($what, 'own ') ? 'teamleader1' : 'admin1')),
        };
        $values = [];
        if ($entity instanceof NewsEntity) {
            $entity->title = $name;
            $entity->rawContent = 'Text.';
        } elseif ($entity instanceof ServerEntity) {
            $entity->name = $name;
            $entity->owner = 'tests';
            $entity->host = $name . '.example.org';
        } elseif ($entity instanceof UserEntity) {
            $entity->username = $name;
        } elseif ($entity instanceof MessageEntity) {
            $entity->sender = $this->persona('player2');
            $entity->subject = $name;
            $entity->content = 'Text.';
            $copy = new MessageRecipientEntity();
            $copy->user = $this->persona('admin1');
            $copy->folder = MessageFolderEnum::INBOX;
            $entity->addRecipient($copy);
        } elseif ($entity instanceof TeamEntity) {
            $entity->name = $name;
            $entity->isDeactivated = $deactivated || $what === 'own deactivated team';
            $entity->isPubliclyJoinable = $what !== 'own team by invitation';
        }
        $this->entityManager->persist($entity);
        if (str_starts_with($what, 'own ')) {
            $this->persona('admin1')->team = $entity;
        } elseif (str_starts_with($what, 'team with a member')) {
            $member = $this->persona('player2');
            $member->team = $entity;
            $entity->members->add($member);
            $values['{member}'] = (string) $member->id;
        }
        if ($what === 'team with a member and an invitation') {
            $invitation = new TeamInvitationEntity();
            $invitation->team = $entity;
            $invitation->invitedUser = $this->persona('player1');
            $invitation->inviter = $this->persona('admin1');
            $this->entityManager->persist($invitation);
        }
        $this->entityManager->flush();
        if ($what === 'server with a token') {
            static::getContainer()->get(ServerApiTokenService::class)->issue($entity);
        }

        return $values + ['{id}' => (string) $entity->id, '{name}' => $name];
    }

    private function persona(string $username): UserEntity
    {
        $user = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => $username]);
        self::assertNotNull($user);

        return $user;
    }
}
