<?php

declare(strict_types=1);

namespace App\Controller;

use App\Enum\PermissionEnum;
use App\Security\MatchServerUser;
use App\Service\MatchApiV0Chat;
use App\Service\MatchApiV0ReportService;
use App\Service\MatchApiV0Settings;
use App\Service\MatchApiV0TeamNames;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Answers the game server plugin from before the match API, for leagues whose
 * servers do not have the new one yet (docs/infrastructure/match-api-v0.md).
 *
 * One address for everything: the field "query" says what the server wants.
 * Errors are put into words by MatchApiV0Subscriber.
 */
#[IsGranted(PermissionEnum::ROLE_MATCH_SERVER->value)]
final class MatchApiV0Controller extends AbstractController
{
    #[Route('%match_api.v0.path%', name: 'app_api_v0', methods: ['POST'])]
    public function answer(
        Request $request,
        #[CurrentUser] MatchServerUser $caller,
        MatchApiV0Settings $settings,
        MatchApiV0ReportService $reportService,
        MatchApiV0TeamNames $teamNames,
        MatchApiV0Chat $chat,
    ): Response {
        if (!$settings->enabled) {
            throw $this->createNotFoundException();
        }

        $form = $request->request;

        return match ($form->getString('query')) {
            MatchApiV0Settings::QUERY_REPORT => new Response(
                $chat->saved($reportService->record($form, $caller->server, $request->getClientIp()), $form->getString('matchType')),
                headers: ['Content-Type' => 'text/plain'],
            ),
            MatchApiV0Settings::QUERY_TEAM_OF_PLAYER => new JsonResponse($teamNames->ofPlayer($form->getString('teamPlayers'))),
            MatchApiV0Settings::QUERY_ALL_TEAMS => new JsonResponse(['teamDump' => $teamNames->ofAllTeams()]),
            default => throw new BadRequestHttpException(),
        };
    }
}
