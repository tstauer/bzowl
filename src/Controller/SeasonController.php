<?php

declare(strict_types=1);

namespace App\Controller;

use App\Enum\PermissionEnum;
use App\Service\Season;
use App\Service\SeasonService;
use DateTimeImmutable;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class SeasonController extends AbstractController
{
    public function __construct(
        private readonly SeasonService $seasonService,
    ) {
    }

    /**
     * The running season comes first, because that is what players check most.
     */
    #[Route('/seasons', name: 'app_season_current', methods: ['GET'])]
    #[IsGranted(PermissionEnum::SEASON_VIEW->value)]
    public function current(): Response
    {
        $now = new DateTimeImmutable();

        return $this->renderSeason($this->seasonService->current($now), $now, withPastSeasons: true);
    }

    #[Route('/seasons/{slug}', name: 'app_season_show', methods: ['GET'])]
    #[IsGranted(PermissionEnum::SEASON_VIEW->value)]
    public function show(string $slug): Response
    {
        $now = new DateTimeImmutable();
        $season = $this->seasonService->findAvailable($slug, $now);
        if ($season === null) {
            throw $this->createNotFoundException(sprintf('The league has no season "%s".', $slug));
        }

        return $this->renderSeason($season, $now, withPastSeasons: false);
    }

    private function renderSeason(Season $season, DateTimeImmutable $now, bool $withPastSeasons): Response
    {
        return $this->render('pages/season/show.html.twig', [
            'season' => $this->seasonService->getViewData($season, $now),
            'pastSeasons' => $withPastSeasons ? $this->seasonService->getPastSeasons($now) : [],
            'isOverview' => $withPastSeasons,
        ]);
    }
}
