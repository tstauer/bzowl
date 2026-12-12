<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\ServerEntity;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Adding or editing a server says which servers belong in the tracker: its
 * players are matched to league accounts by the callsign the server reports
 * (the user, 2026-12-11; docs/domain/servers.md "Business rules").
 */
final class ServerFormPageTest extends WebTestCase
{
    private const string HINT = 'Add only the league\'s own game servers. “Online now” shows each player on them as the league account with the same callsign, taking the name as the server reports it.';

    public function testAddingAServerSaysWhichServersBelongHere(): void
    {
        $client = static::createClient();
        $client->loginUser(static::getContainer()->get(UserRepository::class)->findOneBy(['username' => 'admin1']));

        $crawler = $client->request('GET', '/servers/add');

        self::assertResponseIsSuccessful();
        $hint = $crawler->filter('form[name="server_edit"] .form-section > p.section-lede');
        self::assertSame(self::HINT, trim($hint->text()));
        self::assertSame('server_edit_name', $crawler->filter('form[name="server_edit"] input')->first()->attr('id'), 'the hint stands before the fields');
    }

    public function testEditingAServerSaysItToo(): void
    {
        $client = static::createClient();
        $container = static::getContainer();
        $client->loginUser($container->get(UserRepository::class)->findOneBy(['username' => 'admin1']));
        $entityManager = $container->get(EntityManagerInterface::class);
        $server = new ServerEntity();
        $server->name = 'Form test ' . bin2hex(random_bytes(4));
        $server->owner = 'league';
        $server->host = 'league.bzflag.example';
        $entityManager->persist($server);
        $entityManager->flush();

        try {
            $crawler = $client->request('GET', sprintf('/servers/%d/edit', $server->id));

            self::assertResponseIsSuccessful();
            self::assertSame(self::HINT, trim($crawler->filter('form[name="server_edit"] .form-section > p.section-lede')->text()));
        } finally {
            $entityManager->remove($entityManager->find(ServerEntity::class, $server->id));
            $entityManager->flush();
        }
    }
}
