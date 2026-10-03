<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\MatchEntity;
use App\Entity\MatchResultEntity;
use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use App\Form\Type\MatchCreateType;
use App\Form\Type\MatchDeleteType;
use App\Form\Type\MatchEditType;
use App\Service\MatchRatingService;
use App\Service\MatchService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class MatchController extends AbstractController
{
    public function __construct(
        private readonly MatchService $matchService,
        private readonly MatchRatingService $matchRatingService,
    ) {
    }

    #[Route("matches", name: "app_match_list")]
    #[IsGranted(PermissionEnum::MATCH_VIEW->value)]
    public function list(
        #[MapQueryParameter] int $page = 1,
    ): Response {
        $list = $this->matchService->getListPage($page);
        if ($list === null) {
            throw $this->createNotFoundException(sprintf('Match list page %d does not exist.', $page));
        }

        $canCreateMatch = $this->isGranted(PermissionEnum::MATCH_CREATE->value);

        return $this->render('pages/match/list.html.twig', [
            'matches' => $list->items,
            'pagination' => $list->pagination,
            'canCreateMatch' => $canCreateMatch,
        ]);
    }

    #[Route("/matches/{id}/show", name: "app_match_show")]
    #[IsGranted(PermissionEnum::MATCH_VIEW->value, subject: 'matchEntity')]
    public function show(
        MatchEntity $matchEntity,
    ): Response {
        $match = $this->matchService->getViewData($matchEntity);

        $canEdit = $this->isGranted(PermissionEnum::MATCH_EDIT->value, $matchEntity);
        $canDelete = $this->isGranted(PermissionEnum::MATCH_DELETE->value, $matchEntity);

        return $this->render('pages/match/show.html.twig', [
            'match' => $match,
            'canEdit' => $canEdit,
            'canDelete' => $canDelete,
        ]);
    }

    #[Route("/matches/create", name: "app_match_create", methods: ['GET', 'POST'])]
    #[IsGranted(PermissionEnum::MATCH_CREATE->value)]
    public function create(
        EntityManagerInterface $entityManager,
        Request $request,
        #[CurrentUser] UserEntity $currentUser,
    ): Response {
        $match = new MatchEntity($currentUser);

        // Pre-populate with 2 empty match results
        for ($i = 0; $i < MatchEditType::MIN_TEAMS; $i++) {
            $result = new MatchResultEntity();
            $match->addResult($result);
        }

        $form = $this->createForm(MatchEditType::class, $match);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Rates the match and replays every later match it can affect
            // (a backfilled timestamp reaches into the middle of the chain).
            $this->matchRatingService->applyRatings($match);

            $entityManager->persist($match);
            $entityManager->flush();

            return $this->redirectToRoute('app_match_show', ['id' => $match->id]);
        }

        return $this->render('pages/match/create.html.twig', [
            'form' => $form,
        ]);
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
    ): Response {
        $form = $this->createForm(MatchDeleteType::class, $matchEntity);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $playedAt = $matchEntity->timestamp;
            $entityManager->remove($matchEntity);
            $entityManager->flush();

            // Deleting a rated match pulls it out of the chain: every later
            // rating is rebuilt as if the match had never existed.
            $this->matchRatingService->replayFrom($playedAt);
            $entityManager->flush();

            return $this->redirectToRoute('app_match_list');
        }

        $matchViewData = $this->matchService->getViewData($matchEntity);

        return $this->render('pages/match/delete.html.twig', [
            'form' => $form,
            'match' => $matchViewData,
        ]);
    }

}
