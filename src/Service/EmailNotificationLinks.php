<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\UserEmailEntity;
use App\Entity\UserEntity;
use DateTimeImmutable;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\UriSigner;

/** The signed links in e-mails. Nobody can make one for another player. */
final readonly class EmailNotificationLinks
{
    public function __construct(
        private SiteUrlGenerator $siteUrls,
        private UriSigner $uriSigner,
    ) {
    }

    /** It names the moment it was sent, so only the newest works, and only once. */
    public function confirm(UserEntity $user, DateTimeImmutable $since): string
    {
        return $this->uriSigner->sign(
            $this->siteUrls->generate('app_email_notifications_confirm', ['id' => $user->id, 'since' => $since->getTimestamp()]),
            $since->modify(sprintf('+%d days', UserEmailEntity::CONFIRM_DAYS)),
        );
    }

    /** Works as long as the player has an account, in every e-mail they ever got. */
    public function turnOff(UserEntity $user): string
    {
        return $this->uriSigner->sign($this->siteUrls->generate('app_email_notifications_turn_off', ['id' => $user->id]));
    }

    /**
     * Checked against the public address the link was made from: behind a
     * proxy the request may carry another host.
     */
    public function isSigned(Request $request): bool
    {
        $url = $this->siteUrls->generate((string) $request->attributes->get('_route'), $request->attributes->get('_route_params', []));

        return $this->uriSigner->check($url . '?' . $request->server->getString('QUERY_STRING'));
    }
}
