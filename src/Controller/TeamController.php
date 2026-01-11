<?php

namespace App\Controller;

use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use App\Form\Type\TeamDeleteType;
use App\Form\Type\TeamEditType;
use App\Service\TeamService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class TeamController extends AbstractController
{
    #[Route('/teams', name: 'app_team_list')]
    public function list(TeamService $teamService): Response
    {
        $this->denyAccessUnlessGranted(PermissionEnum::TEAM_VIEW->value);

        $canCreateTeam = $this->isGranted(PermissionEnum::TEAM_CREATE->value);
        $activeTeams = $teamService->getTeamListData();

        return $this->render('pages/team_list.html.twig', [
            'activeTeams' => $activeTeams,
            'canCreateTeam' => $canCreateTeam,
        ]);
    }

    #[Route('/teams/{id}/show', name: 'app_team_show')]
    public function show(
        TeamEntity $teamEntity,
        TeamService $teamService,
    ): Response {
        $this->denyAccessUnlessGranted(PermissionEnum::TEAM_VIEW->value, $teamEntity);
        $team = $teamService->getTeamViewDto($teamEntity, true);

        return $this->render('pages/team_show.html.twig', [
            'team' => $team,
        ]);
    }

    #[Route('/teams/create', name: 'app_team_create')]
    public function create(
        TeamService $teamService,
        Request $request
    ): Response {
        $team = new TeamEntity();
        $this->denyAccessUnlessGranted(PermissionEnum::TEAM_CREATE->value, $team);

        // this case is already covered by TeamVoter, the check here is just for type safety
        if (!$this->getUser() instanceof UserEntity) {
            throw $this->createAccessDeniedException('You must be logged in to create a team.');
        }

        $form = $this->createForm(TeamEditType::class, $team);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $teamService->createTeam($this->getUser(), $team);

            return $this->redirectToRoute('app_team_show', ['id' => $team->id]);
        }

        return $this->render('pages/team_create.html.twig', [
            'form' => $form,
        ]);
    }

    #[Route('/teams/{id}/edit', name: 'app_team_edit')]
    public function edit(
        EntityManagerInterface $entityManager,
        Request $request,
        TeamEntity $team,
    ): Response {
        $this->denyAccessUnlessGranted(PermissionEnum::TEAM_EDIT->value, $team);
        $canCreateTeam = $this->isGranted(PermissionEnum::TEAM_CREATE->value, new TeamEntity());

        $form = $this->createForm(TeamEditType::class, $team);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            return $this->redirectToRoute('app_team_show', ['id' => $team->id]);
        }

        return $this->render('pages/team_edit.html.twig', [
            'canCreateTeam' => $canCreateTeam,
            'form' => $form,
        ]);
    }

    #[Route('/teams/{id}/delete', name: 'app_team_delete')]
    public function delete(
        EntityManagerInterface $entityManager,
        Request $request,
        TeamEntity $teamEntity,
        TeamService $teamService,
    ): Response {
        $this->denyAccessUnlessGranted(PermissionEnum::TEAM_DELETE->value, $teamEntity);

        $form = $this->createForm(TeamDeleteType::class, $teamEntity);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $teamService->deleteTeam($teamEntity);

            return $this->redirectToRoute('app_team_list');
        }

        return $this->render('pages/team_delete.html.twig', [
            'form' => $form,
            'team' => $teamService->getTeamViewDto($teamEntity, false),
        ]);
    }
}
