<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\UserBanEntity;
use App\Entity\UserEntity;
use App\Repository\UserRepository;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/** The title trail shows a callsign as it is: it read "hyatt.<wbr>jamison", code and all. */
final class PlayerTrailTest extends WebTestCase
{
    #[TestWith(['edit', false, 'Edit'])]
    #[TestWith(['delete', false, 'Delete'])]
    #[TestWith(['ban', false, 'Ban'])]
    #[TestWith(['ban', true, 'Ban'])]
    #[TestWith(['ban/lift', true, 'Lift ban'])]
    public function testTheTrailShowsTheCallsignAsItIs(string $page, bool $banned, string $current): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->beginTransaction();
        try {
            $client->request('GET', '/login/test/admin1');
            $player = new UserEntity();
            $player->username = 'trail.Breaker_' . bin2hex(random_bytes(4));
            $entityManager->persist($player);
            if ($banned) {
                $admin = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => 'admin1']);
                self::assertNotNull($admin);
                $entityManager->persist(new UserBanEntity($player, 'Test.', $admin, new DateTimeImmutable(), null));
            }
            $entityManager->flush();

            $crawler = $client->request('GET', sprintf('/users/%d/%s', $player->id, $page));

            self::assertSame(
                ['Players', $player->username, $current],
                $crawler->filter('nav.breadcrumb li')->each(static fn(Crawler $step): string => trim($step->text())),
            );
        } finally {
            $entityManager->rollback();
            $entityManager->close();
        }
    }
}
