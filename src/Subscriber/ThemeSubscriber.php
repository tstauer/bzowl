<?php

declare(strict_types=1);

namespace App\Subscriber;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

final class ThemeSubscriber
{
    public const string THEME_HEADER_NAME = 'X-Theme';

    #[AsEventListener(event: KernelEvents::RESPONSE, priority: -100)]
    public function varyOnTheme(ResponseEvent $event): void
    {
        $response = $event->getResponse();
        if (!$event->isMainRequest()) {
            return;
        }

        $response->setVary([self::THEME_HEADER_NAME], false);
    }
}
