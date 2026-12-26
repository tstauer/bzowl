<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\TeamEntity;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The roster breaks a long callsign at its seams first
 * (design/daylight/README.md "Roster: 17 members and a long callsign"); the
 * name reads and copies whole. Its fit on phones: tests/e2e/team_show.spec.ts.
 */
final class TeamRosterCallsignTest extends WebTestCase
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

    public function testALongCallsignBreaksAtItsSeams(): void
    {
        $users = static::getContainer()->get(UserRepository::class);
        $captain = $users->findOneBy(['username' => 'teamleader1']);
        $member = $users->findOneBy(['username' => 'player2']);
        self::assertNotNull($captain);
        self::assertNotNull($member);
        $member->username = 'xX_ThunderPyramidTeleporter_Xx';
        $team = new TeamEntity($captain);
        $team->name = 'Callsign team ' . bin2hex(random_bytes(3));
        foreach ([$captain, $member] as $user) {
            $user->team = $team;
            $team->members->add($user);
        }
        $this->entityManager->persist($team);
        $this->entityManager->flush();

        $crawler = $this->client->request('GET', sprintf('/teams/%d/show', $team->id));
        self::assertResponseIsSuccessful();

        $link = $crawler->filter(sprintf('table.roster tr[data-member-id="%d"] a.player-cell__name', $member->id));
        self::assertCount(1, $link);
        // The pieces between the <wbr> elements.
        $pieces = [];
        foreach ($link->getNode(0)->childNodes as $node) {
            $pieces[] = $node->nodeName === 'wbr' ? '|' : $node->textContent;
        }
        self::assertSame('xX_Thunder|Pyramid|Teleporter_Xx', implode('', $pieces));
        self::assertSame('xX_ThunderPyramidTeleporter_Xx', $link->text());
    }
}
