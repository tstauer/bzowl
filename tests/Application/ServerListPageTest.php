<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\ServerEntity;
use App\Form\Type\ServerDeleteType;
use DateTimeImmutable;
use DateTimeZone;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Request;

/**
 * The Server Tracker's "Last Update" is a time like any other: a UTC <time> that
 * says its zone, converted in the browser. It used to be a bare "2026-09-26
 * 23:30:00", which players read as their own local time.
 *
 * The pages are rendered from ServerEntity::toArray(), exactly as the controller
 * does, without the live player count lookup that would contact game servers.
 */
final class ServerListPageTest extends WebTestCase
{
    public function testListShowsTheLastUpdateAsAUtcTimeWithItsZone(): void
    {
        $crawler = $this->render('pages/server/list.html.twig', 'app_server_list', [
            'stats' => [$this->server($this->lateSaturdayInBerlin())->toArray()],
            'canAdd' => false,
            'canEdit' => false,
            'canDelete' => false,
        ]);

        $this->assertLastUpdate($crawler->filter('td[data-label="Last Update"]'));
    }

    public function testListSaysNeverWithoutAnUpdate(): void
    {
        $crawler = $this->render('pages/server/list.html.twig', 'app_server_list', [
            'stats' => [$this->server(null)->toArray()],
            'canAdd' => false,
            'canEdit' => false,
            'canDelete' => false,
        ]);

        $cell = $crawler->filter('td[data-label="Last Update"]');
        self::assertSame('Never', trim($cell->text()));
        self::assertCount(0, $cell->filter('time'));
    }

    public function testDeleteConfirmationShowsTheLastUpdateTheSameWay(): void
    {
        $server = $this->server($this->lateSaturdayInBerlin());
        $form = static::getContainer()->get('form.factory')->create(ServerDeleteType::class, $server);

        $crawler = $this->render('pages/server/delete.html.twig', 'app_server_list_delete', [
            'form' => $form->createView(),
            'server' => $server->toArray(),
        ]);

        // The fifth column of the one server row is "Last Update".
        $this->assertLastUpdate($crawler->filter('table.table tbody tr td')->eq(4));
    }

    private function assertLastUpdate(Crawler $cell): void
    {
        self::assertCount(1, $cell);
        $time = $cell->filter('time.when');
        self::assertCount(1, $time, 'the last update must be a time_tag(), not a bare string');
        self::assertSame('2026-09-26T23:30:00+00:00', $time->attr('datetime'));
        self::assertSame('Sat 26 Sep 2026, 23:30 UTC', trim($time->text()));
    }

    // 01:30 on Sunday in Berlin is 23:30 on Saturday in UTC.
    private function lateSaturdayInBerlin(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-09-27 01:30:00', new DateTimeZone('Europe/Berlin'));
    }

    private function server(?DateTimeImmutable $lastPlayerUpdate): ServerEntity
    {
        $server = new ServerEntity();
        $server->name = 'League 1';
        $server->owner = 'admin';
        $server->host = 'league.bzflag.example';
        $server->lastPlayerUpdate = $lastPlayerUpdate;

        return $server;
    }

    /** @param array<string, mixed> $context */
    private function render(string $template, string $route, array $context): Crawler
    {
        static::bootKernel();
        $container = static::getContainer();

        // The base layout's menu macro reads app.request – give it one like the real route.
        $request = Request::create('/servers');
        $request->attributes->set('_route', $route);
        $request->attributes->set('_route_params', []);
        $container->get('request_stack')->push($request);

        return new Crawler($container->get('twig')->render($template, $context));
    }
}
