<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\MatchSearch;
use App\Entity\MatchEntity;
use App\Entity\MatchResultEntity;
use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use App\Form\Type\MatchCreateType;
use App\Form\Type\MatchDeleteType;
use App\Form\Type\MatchEditType;
use App\Repository\MapAliasRepository;
use App\Repository\MatchReportRepository;
use App\Service\MapService;
use App\Service\MatchRatingService;
use App\Service\MatchService;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authorization\Voter\AuthenticatedVoter;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class MatchController extends AbstractController
{
    /** The frame on the match list after a deletion; matches the fragment's id. */
    public const string DELETED_FRAME = 'match-deleted';
    /** How long the deleter is told, from the deletion. */
    public const int DELETED_NOTICE_SECONDS = 900;
    /** The hint's fields; UriSigner adds its signature as "_hash". */
    private const array DELETED_HINT = ['_hash', 'at', 'by', 'deleted', 'played', 'rated'];

    public function __construct(
        private readonly MatchService $matchService,
        private readonly MatchRatingService $matchRatingService,
    ) {
    }

    #[Route("matches", name: "app_match_list")]
    #[IsGranted(PermissionEnum::MATCH_VIEW->value)]
    public function list(
        Request $request,
        ClockInterface $clock,
        MapService $mapService,
        #[MapQueryParameter] int $page = 1,
        #[MapQueryParameter] string $team = '',
        #[MapQueryParameter] string $against = '',
        #[MapQueryParameter] string $map = '',
        // A time it cannot read shows the whole list instead of an error.
        #[MapQueryParameter] string $when = '',
    ): Response {
        $maps = $mapService->played();
        $search = new MatchSearch($team, $against, $when, $maps->spelling($map));
        $now = $clock->now();
        $list = $this->matchService->getListPage($page, $search, $now, $maps);
        if ($list === null) {
            throw $this->createNotFoundException(sprintf('Match list page %d does not exist.', $page));
        }

        $canCreateMatch = $this->isGranted(PermissionEnum::MATCH_CREATE->value);

        return $this->render('pages/match/list.html.twig', [
            'matches' => $list->items,
            'pagination' => $list->pagination,
            'canCreateMatch' => $canCreateMatch,
            'search' => $search,
            'maps' => $maps->names(),
            'years' => $this->matchService->getYears(),
            'months' => $search->months($now),
            // Back after a deletion: the frame that says so. Passed on as it
            // came; the frame checks the signature, so the page depends on its
            // address only. Page links leave it behind.
            'deletedFrameId' => self::DELETED_FRAME,
            'deletedHint' => $this->deletedHint($request),
            'pageParams' => array_fill_keys(self::DELETED_HINT, null),
        ]);
    }

    /** @return array<string, string>|null the hint's strings, or null when one is missing */
    private function deletedHint(Request $request): ?array
    {
        $hint = [];
        foreach (self::DELETED_HINT as $name) {
            $value = $request->query->all()[$name] ?? null;
            if (!is_string($value) || $value === '') {
                return null;
            }
            $hint[$name] = $value;
        }

        return $hint;
    }

    /**
     * The notice on the match list after a deletion (design/daylight "Matches:
     * a notice after deleting a match"): which match, when it was played, and
     * whether later ratings were recalculated, all from the signed hint, as
     * nothing in the database records a deletion. Only for the one who
     * deleted, for a while; anyone else gets nothing to say, as a 200, so the
     * page keeps its frame. The id is a number, not a match: it is gone.
     */
    #[Route('/matches/deleted-notice', name: 'app_match_deleted_notice', methods: ['GET'])]
    #[IsGranted(AuthenticatedVoter::IS_AUTHENTICATED)]
    public function deletedNotice(
        Request $request,
        #[CurrentUser] UserEntity $viewer,
        UriSigner $uriSigner,
        ClockInterface $clock,
        #[MapQueryParameter] int $deleted = 0,
        #[MapQueryParameter] int $by = 0,
        #[MapQueryParameter] int $at = 0,
        #[MapQueryParameter] int $played = 0,
        #[MapQueryParameter] int $rated = 0,
    ): Response {
        $age = $clock->now()->getTimestamp() - $at;
        // Not checkRequest(): behind a proxy the scheme and host may differ.
        $tells = $uriSigner->check($request->getRequestUri()) && $by === $viewer->id && $age < self::DELETED_NOTICE_SECONDS;

        $response = $this->render('pages/match/_deleted_notice.html.twig', [
            'frameId' => self::DELETED_FRAME,
            'matchId' => $tells ? $deleted : null,
            'playedAt' => $tells ? new DateTimeImmutable('@' . $played) : null,
            'rated' => $tells && $rated === 1,
        ]);
        // Per viewer, and it ends after a while.
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }

    #[Route("/matches/{id}/show", name: "app_match_show")]
    #[IsGranted(PermissionEnum::MATCH_VIEW->value, subject: 'matchEntity')]
    public function show(
        MatchEntity $matchEntity,
        MatchReportRepository $matchReportRepository,
        MapAliasRepository $mapAliasRepository,
    ): Response {
        $match = $this->matchService->getViewData($matchEntity);
        $otherMatches = $this->matchService->getOtherMatchesBetween($matchEntity);

        $canEdit = $this->isGranted(PermissionEnum::MATCH_EDIT->value, $matchEntity);
        $canDelete = $this->isGranted(PermissionEnum::MATCH_DELETE->value, $matchEntity);

        return $this->render('pages/match/show.html.twig', [
            'match' => $match,
            'canEdit' => $canEdit,
            'canDelete' => $canDelete,
            'otherMatches' => $otherMatches,
            'server' => $matchEntity->server?->name,
            'map' => $matchEntity->map === null ? null : $mapAliasRepository->rules()->resolve($matchEntity->map),
            'recording' => $matchReportRepository->recordingOf($matchEntity),
        ]);
    }

    #[Route("/matches/create", name: "app_match_create", methods: ['GET', 'POST'])]
    #[IsGranted(PermissionEnum::MATCH_CREATE->value)]
    public function create(
        Request $request,
        #[CurrentUser] UserEntity $currentUser,
    ): Response {
        $match = new MatchEntity($currentUser);

        // Pre-populate with 2 empty match results
        for ($i = 0; $i < MatchEditType::MIN_TEAMS; $i++) {
            $result = new MatchResultEntity();
            $match->addResult($result);
        }

        $form = $this->createForm(MatchEditType::class, $match, ['with_submission_key' => true]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $stored = $this->matchService->enter($match);

            return $this->redirectToRoute('app_match_show', ['id' => $stored->id]);
        }

        // A cached copy would hand out the same key twice, and the second new
        // match would pass for a repeat of the first.
        return $this->render('pages/match/create.html.twig', [
            'form' => $form,
        ])->setPrivate();
    }

    #[Route('/matches/{id}/edit', name: 'app_match_edit', methods: ['GET', 'POST'])]
    #[IsGranted(PermissionEnum::MATCH_EDIT->value, subject: 'matchEntity')]
    public function edit(
        EntityManagerInterface $entityManager,
        Request $request,
        MatchEntity $matchEntity,
    ): Response {
        // Snapshot before handleRequest mutates the entity in place: a match
        // moved into the past must replay the chain from the earlier point.
        $previousTimestamp = $matchEntity->timestamp;

        $form = $this->createForm(MatchEditType::class, $matchEntity);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->matchRatingService->applyRatings($matchEntity, $previousTimestamp);
            $entityManager->flush();

            return $this->redirectToRoute('app_match_show', ['id' => $matchEntity->id]);
        }

        return $this->render('pages/match/edit.html.twig', [
            'form' => $form,
            'match' => $matchEntity,
        ]);
    }

    #[Route('/matches/{id}/delete', name: 'app_match_delete', methods: ['GET', 'POST'])]
    #[IsGranted(PermissionEnum::MATCH_DELETE->value, subject: 'matchEntity')]
    public function delete(
        EntityManagerInterface $entityManager,
        Request $request,
        MatchEntity $matchEntity,
        #[CurrentUser] UserEntity $currentUser,
        UriSigner $uriSigner,
        ClockInterface $clock,
    ): Response {
        $form = $this->createForm(MatchDeleteType::class, $matchEntity);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $playedAt = $matchEntity->timestamp;
            // Read before removing: the id and the results are gone after it.
            // Signed, or anyone could make the list claim a deletion; "at" is
            // the server's, so the notice ends on the server's clock.
            $hint = [
                'at' => $clock->now()->getTimestamp(),
                'by' => $currentUser->id,
                'deleted' => $matchEntity->id,
                'played' => $playedAt->getTimestamp(),
                'rated' => (int) MatchRatingService::rates($matchEntity),
            ];
            $entityManager->remove($matchEntity);
            $entityManager->flush();

            // Deleting a rated match pulls it out of the chain: every later
            // rating is rebuilt as if the match had never existed.
            $this->matchRatingService->replayFrom($playedAt);
            $entityManager->flush();

            $signed = $uriSigner->sign($this->generateUrl('app_match_deleted_notice', $hint));
            parse_str((string) parse_url($signed, PHP_URL_QUERY), $query);

            return $this->redirectToRoute('app_match_list', ['_hash' => $query['_hash']] + $hint);
        }

        $matchViewData = $this->matchService->getViewData($matchEntity);

        return $this->render('pages/match/delete.html.twig', [
            'form' => $form,
            'match' => $matchViewData,
            // The replay's own rule: the type alone would say so for three teams too.
            'changesRatings' => MatchRatingService::rates($matchEntity),
            // A group may hold MATCH_DELETE without MATCH_EDIT.
            'canEdit' => $this->isGranted(PermissionEnum::MATCH_EDIT->value, $matchEntity),
        ]);
    }

}
