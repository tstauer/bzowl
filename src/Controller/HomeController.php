<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\DeactivatedTeamViewData;
use App\Entity\UserEntity;
use App\Service\TeamFormService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authorization\Voter\AuthenticatedVoter;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * The per-viewer parts of the home page, each loaded on its own by a lazy
 * Turbo frame (templates/pages/home.html.twig), so the page itself stays the
 * same for every viewer. The home page itself is DynamicPageController::index.
 */
final class HomeController extends AbstractController
{
    /** The id of the frame the fragment answers (the frame contract). */
    public const string YOUR_TEAM_FRAME = 'home-your-team';

    #[Route('/home/your-team', name: 'app_home_your_team', methods: ['GET'])]
    // Every signed-in user gets the frame (home.html.twig checks app.user), so
    // every signed-in user may load it, whatever their roles.
    #[IsGranted(AuthenticatedVoter::IS_AUTHENTICATED)]
    public function yourTeam(#[CurrentUser] UserEntity $user, TeamFormService $teamFormService): Response
    {
        $team = $user->team;
        // A deactivated team no longer plays: no numbers, only the way out.
        $isDeactivated = $team !== null && $team->isDeactivated;

        $response = $this->render('pages/home/_your_team.html.twig', [
            'frameId' => self::YOUR_TEAM_FRAME,
            'deactivatedTeam' => $isDeactivated ? new DeactivatedTeamViewData($team->id, $team->name) : null,
            'yourTeam' => $team !== null && !$isDeactivated ? $teamFormService->getYourTeamViewData($team) : null,
        ]);

        // Per viewer: never stored by a shared cache.
        $response->setPrivate();

        return $response;
    }
}
