<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\MatchApi\ResolvedLineupTeam;
use App\Entity\MatchResultEntity;
use App\Enum\PermissionEnum;
use App\Security\MatchServerUser;
use App\Service\MatchApiRequestParser;
use App\Service\MatchApiRules;
use App\Service\MatchApiTeams;
use App\Service\MatchLineupService;
use App\Service\MatchReportService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * The match API for game servers: JSON in, JSON out, a token per server.
 *
 * Refusals are thrown as MatchApiException and turned into JSON by
 * App\Subscriber\MatchApiSubscriber, like every other error below /api/.
 * The format is described in docs/infrastructure/match-api.md.
 */
#[IsGranted(PermissionEnum::ROLE_MATCH_SERVER->value)]
final class MatchApiController extends AbstractController
{
    /**
     * At any time: who is in which league team? The game shows the name next to the player.
     */
    #[Route('/api/v1/teams', name: 'app_api_teams', methods: ['GET'])]
    public function teams(MatchApiTeams $teams): JsonResponse
    {
        return new JsonResponse(['status' => 'ok', 'teams' => $teams->all()]);
    }

    /**
     * Before a match: which league team plays on which colour? Stores nothing.
     */
    #[Route('/api/v1/matches/lineup', name: 'app_api_match_lineup', methods: ['POST'])]
    public function lineup(
        Request $request,
        MatchApiRequestParser $parser,
        MatchLineupService $lineupService,
        MatchApiRules $rules,
    ): JsonResponse {
        $resolved = $lineupService->resolve($parser->parseLineup($request->getContent()));

        return new JsonResponse([
            'status' => 'ok',
            // In the order of the request. A side without a league team has no id and no name.
            'teams' => array_map(static fn(ResolvedLineupTeam $side): array => [
                'color' => $side->color,
                'team_id' => $side->team?->id,
                'team_name' => $side->team?->name,
            ], $resolved),
            'rules' => $rules->toArray(),
        ]);
    }

    /**
     * After a match: store it. The same report sent twice is stored once.
     */
    #[Route('/api/v1/matches', name: 'app_api_match_report', methods: ['POST'])]
    public function report(
        Request $request,
        #[CurrentUser] MatchServerUser $caller,
        MatchApiRequestParser $parser,
        MatchReportService $reportService,
    ): JsonResponse {
        $result = $reportService->record(
            $parser->parseReport($request->getContent()),
            $caller->server,
            $request->getClientIp(),
        );
        $match = $result->match;

        return new JsonResponse(
            [
                'status' => 'ok',
                'match_id' => $match->id,
                'duplicate' => $result->duplicate,
                'url' => $this->generateUrl('app_match_show', ['id' => $match->id], UrlGeneratorInterface::ABSOLUTE_URL),
                'teams' => array_values(array_map(static fn(MatchResultEntity $side): array => [
                    'team_id' => $side->team?->id,
                    'team_name' => $side->team?->name,
                    'score' => $side->score,
                    'old_rating' => $side->oldRating,
                    'new_rating' => $side->newRating,
                ], $match->results->toArray())),
                'warnings' => $result->warnings,
            ],
            $result->duplicate ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }
}
