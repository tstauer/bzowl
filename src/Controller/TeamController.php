<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use App\Form\Type\TeamDeleteType;
use App\Form\Type\TeamEditType;
use App\Service\TeamService;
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
        $activeTeams = $teamService->getListViewData();

        return $this->render('pages/team/list.html.twig', [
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
        $team = $teamService->getViewData($teamEntity, true);

        return $this->render('pages/team/show.html.twig', [
            'team' => $team,
        ]);
    }

    #[Route('/teams/create', name: 'app_team_create')]
    public function create(
        TeamService $teamService,
        Request $request
    ): Response {
        $teamEntity = new TeamEntity();
        $this->denyAccessUnlessGranted(PermissionEnum::TEAM_CREATE->value, $teamEntity);
        if (!$this->getUser() instanceof UserEntity) {
            throw $this->createAccessDeniedException('You must be logged in to create a team.');
        }

        $form = $this->createForm(TeamEditType::class, $teamEntity);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $teamService->createTeam($this->getUser(), $teamEntity);

            return $this->redirectToRoute('app_team_show', ['id' => $teamEntity->id]);
        }

        return $this->render('pages/team/create.html.twig', [
            'form' => $form,
        ]);
    }

    #[Route('/teams/{id}/edit', name: 'app_team_edit')]
    public function edit(
        Request $request,
        TeamEntity $teamEntity,
        TeamService $teamService,
    ): Response {
        $this->denyAccessUnlessGranted(PermissionEnum::TEAM_EDIT->value, $teamEntity);
        if (!$this->getUser() instanceof UserEntity) {
            throw $this->createAccessDeniedException('You must be logged in to edit a team.');
        }

        $form = $this->createForm(TeamEditType::class, $teamEntity);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $teamService->updateTeam($this->getUser(), $form->getData());

            return $this->redirectToRoute('app_team_show', ['id' => $teamEntity->id]);
        }

        return $this->render('pages/team/edit.html.twig', [
            'form' => $form,
        ]);
    }

    #[Route('/teams/{id}/delete', name: 'app_team_delete')]
    public function delete(
        Request $request,
        TeamEntity $teamEntity,
        TeamService $teamService,
    ): Response {
        $this->denyAccessUnlessGranted(PermissionEnum::TEAM_DELETE->value, $teamEntity);
        if (!$this->getUser() instanceof UserEntity) {
            throw $this->createAccessDeniedException('You must be logged in to delete a team.');
        }

        $form = $this->createForm(TeamDeleteType::class, $teamEntity);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $teamService->deleteTeam($this->getUser(), $teamEntity);

            return $this->redirectToRoute('app_team_list');
        }

        return $this->render('pages/team/delete.html.twig', [
            'form' => $form,
            'team' => $teamService->getViewData($teamEntity, false),
        ]);
    }
}
