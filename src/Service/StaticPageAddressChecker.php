<?php

declare(strict_types=1);

namespace App\Service;

use App\Enum\FixedPageEnum;
use App\Repository\PathRepository;
use App\Repository\StaticPagesRepository;
use App\Repository\StaticPageVersionRepository;
use Symfony\Component\Routing\RouterInterface;

/** Which addresses the league can give its own pages (docs/domain/static-pages.md "Addresses"). */
final readonly class StaticPageAddressChecker
{
    /**
     * Not known to the router in lower case: "api", "assets", and "build" have
     * their own firewalls (security.yaml), "pm" and "online" are old addresses
     * that lead elsewhere (App\Controller\OldAddressController).
     */
    private const array RESERVED = ['api', 'assets', 'build', 'pm', 'online'];

    public function __construct(
        private RouterInterface $router,
        private PathRepository $pathRepository,
        private StaticPagesRepository $pagesRepository,
        private StaticPageVersionRepository $versionRepository,
    ) {
    }

    /**
     * @param string      $name without the slashes, such as "Map-list"
     * @param string|null $own  the name a renamed page has now, null for a new page
     */
    public function isTaken(string $name, ?string $own = null): bool
    {
        $name = mb_strtolower($name);
        $address = '/' . $name . '/';
        if (in_array($name, self::RESERVED, true) || $this->isPartOfTheWebsite($address)) {
            return true;
        }
        if ($own !== null && mb_strtolower($own) === $name) {
            return false;
        }

        return $this->pathRepository->findByRequestPath($address) !== null
            || FixedPageEnum::tryFromAddress($address) !== null
            // Left by a save in the same moment as a delete. A new page shows it, so an admin can clean up.
            || ($own !== null && ($this->pagesRepository->findByAddress($address) !== null || $this->versionRepository->findLatest($address) !== null));
    }

    private function isPartOfTheWebsite(string $address): bool
    {
        $context = $this->router->getContext();
        // The form is sent with POST, and most pages answer only to GET.
        $this->router->setContext((clone $context)->setMethod('GET'));
        try {
            return $this->router->match($address)['_route'] !== 'app_dynamic_page';
        } finally {
            $this->router->setContext($context);
        }
    }
}
