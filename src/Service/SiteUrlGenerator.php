<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouterInterface;

/**
 * Absolute links that leave the request, such as those in private messages,
 * built from DEFAULT_URI. During a request the router takes the host from
 * the Host header, which a client can forge; a forged link in a message is
 * clickable once addresses become links (the Symfony experts, 2026-11-07).
 */
final readonly class SiteUrlGenerator
{
    public function __construct(
        private RouterInterface $router,
        #[Autowire(env: 'DEFAULT_URI')]
        private string $defaultUri,
    ) {
    }

    /** @param array<string, mixed> $parameters */
    public function generate(string $route, array $parameters = []): string
    {
        // The request listener writes to the shared context, so swap it, not change it.
        $requestContext = $this->router->getContext();
        $this->router->setContext(RequestContext::fromUri($this->defaultUri));
        try {
            return $this->router->generate($route, $parameters, UrlGeneratorInterface::ABSOLUTE_URL);
        } finally {
            $this->router->setContext($requestContext);
        }
    }
}
