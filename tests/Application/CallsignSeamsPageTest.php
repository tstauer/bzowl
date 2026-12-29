<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\MatchEntity;
use App\Entity\MatchResultEntity;
use App\Entity\TeamEntity;
use App\Entity\TeamInvitationEntity;
use App\Entity\UserEntity;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Where a cell or a line lets a long name break anywhere, a callsign has its
 * seams, so an ordinary one breaks there and not inside a word
 * (design/daylight/README.md "Long names outside tables"). It reads and
 * copies whole, and stays text. The roster has its own test.
 */
final class CallsignSeamsPageTest extends WebTestCase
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

    /** @return iterable<string, array{string, string}> */
    public static function callsigns(): iterable
    {
        yield 'two words' => ['candido.seamtest', 'candido.|seamtest'];
        yield 'signs of HTML' => ['<b>bold_seam</b>', '<b>bold_|seam</b>'];
    }

    #[DataProvider('callsigns')]
    public function testThePlayersOfAMatch(string $callsign, string $pieces): void
    {
        [$player, $match] = $this->persistPlayerWithMatch($callsign);

        $crawler = $this->client->request('GET', sprintf('/matches/%d/show', $match->id));

        self::assertResponseIsSuccessful();
        $this->assertBreaksAtItsSeams($pieces, $crawler->filter(sprintf('.lineup__player a[href="/users/%d/show"]', $player->id)));
    }

    #[DataProvider('callsigns')]
    public function testWhoEnteredAMatchInTheListOfATeam(string $callsign, string $pieces): void
    {
        [$player] = $this->persistPlayerWithMatch($callsign);

        $crawler = $this->client->request('GET', sprintf('/teams/%d/show', $player->team->id));

        self::assertResponseIsSuccessful();
        $this->assertBreaksAtItsSeams($pieces, $crawler->filter('.team-matches__by a'));
        // Phones read it in the line under the match.
        $meta = $crawler->filter('.team-matches__meta');
        self::assertStringEndsWith(' by ' . $callsign, $meta->text());
        self::assertStringEndsWith(' by ' . $pieces, $this->pieces($meta));
    }

    #[DataProvider('callsigns')]
    public function testWhoSentAnInvitation(string $callsign, string $pieces): void
    {
        [$inviter] = $this->persistPlayerWithMatch($callsign);
        $invited = $this->persistUser('seams-' . bin2hex(random_bytes(4)));
        $invitation = new TeamInvitationEntity();
        $invitation->team = $inviter->team;
        $invitation->inviter = $inviter;
        $invitation->invitedUser = $invited;
        $this->entityManager->persist($invitation);
        $this->entityManager->flush();
        $this->client->request('GET', '/login/test/' . $invited->username);

        $crawler = $this->client->request('GET', '/teams/invitations');

        self::assertResponseIsSuccessful();
        $this->assertBreaksAtItsSeams($pieces, $crawler->filter('.invitations-table td.col-wide a'));
        // Phones read it in the line under the team.
        $meta = $crawler->filter('.invitations-table .row-meta');
        self::assertStringStartsWith('invited by ' . $callsign . ' · expires ', $meta->text());
        self::assertStringStartsWith('invited by ' . $pieces . ' · ', $this->pieces($meta));
    }

    private function assertBreaksAtItsSeams(string $pieces, Crawler $link): void
    {
        self::assertCount(1, $link);
        self::assertSame($pieces, $this->pieces($link));
        self::assertSame(str_replace('|', '', $pieces), $link->text());
    }

    /** The text of an element, with "|" where a <wbr> stands. */
    private function pieces(Crawler $element): string
    {
        $pieces = '';
        foreach ($element->getNode(0)->childNodes as $node) {
            $pieces .= 'wbr' === $node->nodeName ? '|' : $node->textContent;
        }

        return trim((string) preg_replace('/\s+/', ' ', $pieces));
    }

    /** @return array{UserEntity, MatchEntity} a player on a team, who played and entered its one match */
    private function persistPlayerWithMatch(string $callsign): array
    {
        $player = $this->persistUser($callsign);
        $team = new TeamEntity($player);
        $team->name = 'seams-' . bin2hex(random_bytes(6));
        $team->members->add($player);
        $player->team = $team;
        $this->entityManager->persist($team);

        $match = new MatchEntity($player);
        $match->timestamp = new DateTimeImmutable('-1 day');
        $result = new MatchResultEntity();
        $result->team = $team;
        $result->addParticipant($player);
        $match->addResult($result);
        $this->entityManager->persist($match);
        $this->entityManager->flush();

        return [$player, $match];
    }

    private function persistUser(string $username): UserEntity
    {
        $user = new UserEntity();
        $user->username = $username;
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }
}
