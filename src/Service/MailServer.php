<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Bundle\FrameworkBundle\Routing\Attribute\AsRoutingConditionService;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Twig\Attribute\AsTwigFunction;

/**
 * Whether the operator set up a mail server. Without one no e-mail is made,
 * and nothing on the website offers any: it would only fail in the worker
 * (docs/domain/messaging.md).
 */
#[AsRoutingConditionService('mail_server')]
final readonly class MailServer
{
    public function __construct(
        #[Autowire(env: 'MAILER_DSN')]
        private string $dsn,
    ) {
    }

    #[AsTwigFunction('has_mail_server')]
    public function isConfigured(): bool
    {
        return $this->dsn !== '' && !str_starts_with($this->dsn, 'null:');
    }
}
