<?php

namespace App\Controller;

use App\Entity\MatchEntity;
use App\Entity\MatchResultEntity;
use App\Enum\PermissionEnum;
use App\Form\Type\MatchCreateType;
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
        $this->denyAccessUnlessGranted(PermissionEnum::MATCH_VIEW->value);
        $match = $this->matchService->getViewData($matchEntity);

        return $this->render('pages/match/show.html.twig', [
            'match' => $match,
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
        for ($i = 0; $i < 2; $i++) {
            $result = new MatchResultEntity();
            $match->addResult($result);
        }

        $form = $this->createForm(MatchCreateType::class, $match);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {

            $entityManager->persist($match);
            $entityManager->flush();

            return $this->redirectToRoute('app_match_show', ['id' => $match->id]);
        }

        return $this->render('pages/match/create.html.twig', [
            'form' => $form,
        ]);
    }
}
