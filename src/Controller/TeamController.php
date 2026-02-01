<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use App\Form\Type\TeamDeleteType;
use App\Form\Type\TeamEditType;
use App\Form\Type\TeamJoinType;
use App\Form\Type\TeamLeaveType;
use App\Form\Type\TeamReactivateType;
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
        $canReactivateTeams = $this->isGranted(PermissionEnum::TEAM_REACTIVATE->value);
        $hasDeactivatedTeams = $canReactivateTeams && $teamService->hasDeactivatedTeams();
        $currentUser = $this->getUser();
        $isTeamless = $currentUser instanceof UserEntity && !$currentUser->team;
        $activeTeams = $teamService->getListViewData();

        return $this->render('pages/team/list.html.twig', [
            'activeTeams' => $activeTeams,
            'canCreateTeam' => $canCreateTeam,
            'canReactivateTeams' => $canReactivateTeams,
            'hasDeactivatedTeams' => $hasDeactivatedTeams,
            'isTeamless' => $isTeamless,
        ]);
    }

    #[Route('/teams/{id}/show', name: 'app_team_show')]
    public function show(
        TeamEntity $teamEntity,
        TeamService $teamService,
    ): Response {
        $this->denyAccessUnlessGranted(PermissionEnum::TEAM_VIEW->value, $teamEntity);
        if ($teamEntity->isDeactivated) {
            throw $this->createNotFoundException('Team not found.');
        }

        $currentUser = $this->getUser();
        $isMember = $currentUser instanceof UserEntity
            && $currentUser->team?->id === $teamEntity->id;
        $canJoin = $currentUser instanceof UserEntity
            && !$currentUser->team
            && $teamEntity->isPubliclyJoinable;
        $canLeave = $isMember
            && $teamEntity->owner?->id !== $currentUser->id;
        $team = $teamService->getViewData($teamEntity, true);

        return $this->render('pages/team/show.html.twig', [
            'team' => $team,
            'canJoin' => $canJoin,
            'canLeave' => $canLeave,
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
        if ($teamEntity->isDeactivated) {
            throw $this->createNotFoundException('Team not found.');
        }
        $userEntity = $this->getUser();
        if (!$userEntity instanceof UserEntity) {
            throw $this->createAccessDeniedException('You must be logged in to edit a team.');
        }

        $form = $this->createForm(TeamEditType::class, $teamEntity);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $teamService->updateTeam($userEntity, $form->getData());

            return $this->redirectToRoute('app_team_show', ['id' => $teamEntity->id]);
        }

        return $this->render('pages/team/edit.html.twig', [
            'form' => $form,
        ]);
    }

    #[Route('/teams/{id}/deactivate', name: 'app_team_deactivate')]
    public function deactivate(
        Request $request,
        TeamEntity $teamEntity,
        TeamService $teamService,
    ): Response {
        $this->denyAccessUnlessGranted(PermissionEnum::TEAM_DEACTIVATE->value, $teamEntity);
        if ($teamEntity->isDeactivated) {
            throw $this->createNotFoundException('Team not found.');
        }
        if (!$this->getUser() instanceof UserEntity) {
            throw $this->createAccessDeniedException('You must be logged in to deactivate a team.');
        }

        $teamView = $teamService->getViewData($teamEntity, false);
        if (!$teamView->hasMatches) {
            return $this->redirectToRoute('app_team_delete', ['id' => $teamEntity->id]);
        }

        $form = $this->createForm(TeamDeleteType::class, $teamEntity);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $teamService->deactivateTeam($this->getUser(), $teamEntity);

            return $this->redirectToRoute('app_team_list');
        }

        return $this->render('pages/team/delete.html.twig', [
            'form' => $form,
            'team' => $teamView,
        ]);
    }

    #[Route('/teams/{id}/delete', name: 'app_team_delete')]
    public function delete(
        Request $request,
        TeamEntity $teamEntity,
        TeamService $teamService,
    ): Response {
        $this->denyAccessUnlessGranted(PermissionEnum::TEAM_DELETE->value, $teamEntity);
        if ($teamEntity->isDeactivated) {
            throw $this->createNotFoundException('Team not found.');
        }
        if (!$this->getUser() instanceof UserEntity) {
            throw $this->createAccessDeniedException('You must be logged in to delete a team.');
        }

        $teamView = $teamService->getViewData($teamEntity, false);
        if ($teamView->hasMatches) {
            return $this->redirectToRoute('app_team_deactivate', ['id' => $teamEntity->id]);
        }

        $form = $this->createForm(TeamDeleteType::class, $teamEntity);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $teamService->deleteTeam($this->getUser(), $teamEntity);

            return $this->redirectToRoute('app_team_list');
        }

        return $this->render('pages/team/delete.html.twig', [
            'form' => $form,
            'team' => $teamView,
            'actionLabel' => 'Delete',
            'actionVerb' => 'delete',
            'actionReason' => 'This team has no matches yet and will be permanently deleted.',
        ]);
    }

    #[Route('/teams/{id}/join', name: 'app_team_join', methods: ['GET', 'POST'])]
    public function join(
        Request $request,
        TeamEntity $teamEntity,
        TeamService $teamService,
    ): Response {
        $this->denyAccessUnlessGranted(PermissionEnum::TEAM_VIEW->value, $teamEntity);
        if ($teamEntity->isDeactivated) {
            throw $this->createNotFoundException('Team not found.');
        }

        $user = $this->getUser();
        if (!$user instanceof UserEntity) {
            throw $this->createAccessDeniedException('You must be logged in to join a team.');
        }
        if ($user->team) {
            throw $this->createAccessDeniedException('You are already in a team.');
        }
        if (!$teamEntity->isPubliclyJoinable) {
            throw $this->createAccessDeniedException('This team is invite-only.');
        }

        $form = $this->createForm(TeamJoinType::class, $teamEntity);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $teamService->joinTeam($user, $teamEntity);

            return $this->redirectToRoute('app_team_show', ['id' => $teamEntity->id]);
        }

        return $this->render('pages/team/join.html.twig', [
            'form' => $form,
            'team' => $teamService->getViewData($teamEntity, false),
        ]);
    }

    #[Route('/teams/{id}/leave', name: 'app_team_leave', methods: ['GET', 'POST'])]
    public function leave(
        Request $request,
        TeamEntity $teamEntity,
        TeamService $teamService,
    ): Response {
        $this->denyAccessUnlessGranted(PermissionEnum::TEAM_VIEW->value, $teamEntity);
        if ($teamEntity->isDeactivated) {
            throw $this->createNotFoundException('Team not found.');
        }

        $user = $this->getUser();
        if (!$user instanceof UserEntity) {
            throw $this->createAccessDeniedException('You must be logged in to leave a team.');
        }
        if ($user->team?->id !== $teamEntity->id) {
            throw $this->createAccessDeniedException('You are not a member of this team.');
        }
        if ($teamEntity->owner?->id === $user->id) {
            throw $this->createAccessDeniedException('Team owners must transfer ownership before leaving.');
        }

        $form = $this->createForm(TeamLeaveType::class, $teamEntity);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $teamService->leaveTeam($user, $teamEntity);

            return $this->redirectToRoute('app_team_list');
        }

        return $this->render('pages/team/leave.html.twig', [
            'form' => $form,
            'team' => $teamService->getViewData($teamEntity, false),
        ]);
    }

    #[Route('/teams/reactivate', name: 'app_team_reactivate', methods: ['GET', 'POST'])]
    public function reactivate(
        Request $request,
        TeamService $teamService,
    ): Response {
        $this->denyAccessUnlessGranted(PermissionEnum::TEAM_REACTIVATE->value);

        $user = $this->getUser();
        if (!$user instanceof UserEntity) {
            throw $this->createAccessDeniedException('You must be logged in to reactivate teams.');
        }

        $form = $this->createForm(TeamReactivateType::class);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $team = $form->get('team')->getData();
            $owner = $form->get('owner')->getData();
            if (!$team instanceof TeamEntity || !$owner instanceof UserEntity) {
                throw $this->createNotFoundException('Invalid team or owner selection.');
            }
            if (!$team->isDeactivated) {
                throw $this->createNotFoundException('Only deactivated teams can be reactivated.');
            }
            if ($owner->team) {
                throw $this->createAccessDeniedException('Selected owner must be teamless.');
            }

            $teamService->reactivateTeam($user, $team, $owner);

            return $this->redirectToRoute('app_team_show', ['id' => $team->id]);
        }

        return $this->render('pages/team/reactivate.html.twig', [
            'form' => $form,
        ]);
    }
}
