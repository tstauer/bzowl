<?php

namespace App\Controller;

use App\Entity\MatchEntity;
use App\Entity\MatchResultEntity;
use App\Enum\PermissionEnum;
use App\Form\Type\MatchCreateType;
use App\Form\Type\MatchDeleteType;
use App\Form\Type\MatchEditType;
use App\Service\MatchService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class MatchController extends AbstractController
{
    public function __construct(
        private readonly MatchService $matchService,
    ) {
    }

    #[Route("matches")]
    public function list(): Response
    {
        $this->denyAccessUnlessGranted(PermissionEnum::MATCH_VIEW->value);
        $matches = $this->matchService->getListViewData();
        $canCreateMatch = $this->isGranted(PermissionEnum::MATCH_CREATE->value);

        return $this->render('pages/match/list.html.twig', [
            'matches' => $matches,
            'canCreateMatch' => $canCreateMatch,
        ]);
    }

    #[Route("/matches/{id}/show", name: "app_match_show")]
    public function show(
        MatchEntity $matchEntity,
    ): Response {
        $this->denyAccessUnlessGranted(PermissionEnum::MATCH_VIEW->value, $matchEntity);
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
    public function create(
        EntityManagerInterface $entityManager,
        Request $request,
    ): Response {
        $this->denyAccessUnlessGranted(PermissionEnum::MATCH_CREATE->value);

        $match = new MatchEntity();

        // Pre-populate with 2 empty match results
        for ($i = 0; $i < MatchEditType::MIN_TEAMS; $i++) {
            $result = new MatchResultEntity();
            $match->addResult($result);
        }

        $form = $this->createForm(MatchEditType::class, $match);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->matchService->applyRatings($match);

            $entityManager->persist($match);
            $entityManager->flush();

            return $this->redirectToRoute('app_match_show', ['id' => $match->id]);
        }

        return $this->render('pages/match/create.html.twig', [
            'form' => $form,
        ]);
    }

    #[Route('/matches/{id}/edit', name: 'app_match_edit', methods: ['GET', 'POST'])]
    public function edit(
        EntityManagerInterface $entityManager,
        Request $request,
        MatchEntity $matchEntity,
    ): Response {
        $this->denyAccessUnlessGranted(PermissionEnum::MATCH_EDIT->value, $matchEntity);

        $form = $this->createForm(MatchEditType::class, $matchEntity);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->matchService->applyRatings($matchEntity);
            $entityManager->flush();

            return $this->redirectToRoute('app_match_show', ['id' => $matchEntity->id]);
        }

        return $this->render('pages/match/edit.html.twig', [
            'form' => $form,
            'match' => $matchEntity,
        ]);
    }

    #[Route('/matches/{id}/delete', name: 'app_match_delete', methods: ['GET', 'POST'])]
    public function delete(
        EntityManagerInterface $entityManager,
        Request $request,
        MatchEntity $matchEntity,
    ): Response {
        $this->denyAccessUnlessGranted(PermissionEnum::MATCH_DELETE->value, $matchEntity);

        $form = $this->createForm(MatchDeleteType::class, $matchEntity);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->remove($matchEntity);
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
