<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\SiteUrlGenerator;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouterInterface;

/**
 * Links that leave the request (private messages, e-mail) come from
 * DEFAULT_URI, never from the request's Host header, which a client can
 * forge (the Symfony experts, the user, 2026-11-07).
 */
final class SiteUrlGeneratorTest extends KernelTestCase
{
    public function testALinkIgnoresAForgedHost(): void
    {
        self::bootKernel();
        $router = static::getContainer()->get(RouterInterface::class);
        $router->setContext(new RequestContext(host: 'evil.test', scheme: 'https'));

        $url = static::getContainer()->get(SiteUrlGenerator::class)->generate('app_team_show', ['id' => 7, '_fragment' => 'invitation']);

        self::assertSame($_SERVER['DEFAULT_URI'] . '/teams/7/show#invitation', $url);
    }

    public function testTheRequestKeepsItsOwnContext(): void
    {
        self::bootKernel();
        $router = static::getContainer()->get(RouterInterface::class);
        $context = new RequestContext(host: 'evil.test');
        $router->setContext($context);

        static::getContainer()->get(SiteUrlGenerator::class)->generate('app_team_list');

        self::assertSame($context, $router->getContext());
    }
}
