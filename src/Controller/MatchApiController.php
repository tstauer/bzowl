<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\MatchApi\ResolvedLineupTeam;
use App\Enum\PermissionEnum;
use App\Service\MatchApiRequestParser;
use App\Service\MatchApiRules;
use App\Service\MatchLineupService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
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
}
