<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\MatchEntity;
use App\Entity\MatchParticipationEntity;
use App\Entity\MatchReportEntity;
use App\Entity\MatchResultEntity;
use App\Entity\MessageRecipientEntity;
use App\Entity\NewsEntity;
use App\Entity\ServerEntity;
use App\Entity\UserBanEntity;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** A list with nothing in it says so in one quiet sentence, the same on every page (design/daylight, .empty). */
final class EmptyListPageTest extends WebTestCase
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

    /** @param list<class-string> $emptied */
    #[DataProvider('lists')]
    public function testAnEmptyListSaysSoInOneSentence(string $path, array $emptied, string $sentence): void
    {
        foreach ($emptied as $entity) {
            $this->entityManager->createQuery('DELETE FROM ' . $entity)->execute();
        }
        $this->client->loginUser(static::getContainer()->get(UserRepository::class)->findOneBy(['username' => 'player1']));

        $crawler = $this->client->request('GET', $path);

        self::assertResponseIsSuccessful();
        self::assertSame([$sentence], $crawler->filter('main p.page-empty')->each(static fn($line): string => $line->text()));
    }

    /** @return iterable<string, array{string, list<class-string>, string}> */
    public static function lists(): iterable
    {
        yield 'news' => ['/news', [NewsEntity::class], 'No news entries found.'];
        yield 'matches' => ['/matches', [MatchParticipationEntity::class, MatchResultEntity::class, MatchReportEntity::class, MatchEntity::class], 'No matches yet.'];
        yield 'servers' => ['/servers', [ServerEntity::class], 'No servers found.'];
        yield 'messages' => ['/messages', [MessageRecipientEntity::class], 'No messages to display'];
        yield 'bans' => ['/bans', [UserBanEntity::class, NewsEntity::class], 'Nobody is banned, and no ban ended in the last 12 months.'];
    }
}
