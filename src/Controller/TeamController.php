<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\TeamEntity;
use App\Entity\TeamInvitationEntity;
use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use App\Form\Type\TeamDeleteType;
use App\Form\Type\TeamEditType;
use App\Form\Type\TeamJoinType;
use App\Form\Type\TeamLeaveType;
use App\Form\Type\TeamReactivateType;
use App\Message\AcceptTeamInvitationMessage;
use App\Message\DeclineTeamInvitationMessage;
use App\Message\RevokeTeamInvitationMessage;
use App\Repository\TeamInvitationRepository;
use App\Service\TeamService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;

final class TeamController extends AbstractController
{
    public function __construct(
        private readonly MessageBusInterface $messageBus,
        private readonly TeamService $teamService,
        private readonly TeamInvitationRepository $teamInvitationRepository,
    ) {
    }

    #[Route('/teams', name: 'app_team_list')]
    public function list(): Response
    {
        $this->denyAccessUnlessGranted(PermissionEnum::TEAM_VIEW->value);

        $canCreateTeam = $this->isGranted(PermissionEnum::TEAM_CREATE->value);
        $canReactivateTeams = $this->isGranted(PermissionEnum::TEAM_REACTIVATE->value);
        $hasDeactivatedTeams = $canReactivateTeams && $this->teamService->hasDeactivatedTeams();
        $currentUser = $this->getUser();
        $isTeamless = $currentUser instanceof UserEntity && !$currentUser->team;
        $activeTeams = $this->teamService->getListViewData();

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
    ): Response {
        $this->denyAccessUnlessGranted(PermissionEnum::TEAM_VIEW->value, $teamEntity);
        if ($teamEntity->isDeactivated) {
            throw $this->createNotFoundException('Team not found.');
        }

        $currentUser = $this->getUser();
        $isMember = $currentUser instanceof UserEntity && $currentUser->isMember($teamEntity);
        $canInvite = $this->isGranted(PermissionEnum::TEAM_INVITE_CREATE->value, $teamEntity);
        $canJoin = $this->isGranted(PermissionEnum::TEAM_JOIN->value, $teamEntity);
        $canLeave = $isMember && $currentUser->isTeamOwner($teamEntity);
        $team = $this->teamService->getViewData($teamEntity, true);

        // Show pending invitations to team members, owners, and admins
        $pendingInvitations = [];
        if ($this->isGranted(PermissionEnum::TEAM_INVITATION_VIEW->value, $teamEntity)) {
            $pendingInvitations = $this->teamInvitationRepository->findPendingInvitationsForTeam($teamEntity);
        }

        return $this->render('pages/team/show.html.twig', [
            'team' => $team,
            'canJoin' => $canJoin,
            'canLeave' => $canLeave,
            'canInvite' => $canInvite,
            'pendingInvitations' => $pendingInvitations,
        ]);
    }

    #[Route('/teams/create', name: 'app_team_create')]
    public function create(
        Request $request,
    ): Response {
        $teamEntity = new TeamEntity();
        $this->denyAccessUnlessGranted(PermissionEnum::TEAM_CREATE->value, $teamEntity);
        if (!$this->getUser() instanceof UserEntity) {
            throw $this->createAccessDeniedException('You must be logged in to create a team.');
        }

        $form = $this->createForm(TeamEditType::class, $teamEntity);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->teamService->createTeam($this->getUser(), $teamEntity);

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
            $this->teamService->updateTeam($userEntity, $form->getData());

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
    ): Response {
        $this->denyAccessUnlessGranted(PermissionEnum::TEAM_DEACTIVATE->value, $teamEntity);
        if ($teamEntity->isDeactivated) {
            throw $this->createNotFoundException('Team not found.');
        }
        if (!$this->getUser() instanceof UserEntity) {
            throw $this->createAccessDeniedException('You must be logged in to deactivate a team.');
        }

        $teamView = $this->teamService->getViewData($teamEntity, false);
        if (!$teamView->hasMatches) {
            return $this->redirectToRoute('app_team_delete', ['id' => $teamEntity->id]);
        }

        $form = $this->createForm(TeamDeleteType::class, $teamEntity);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->teamService->deactivateTeam($this->getUser(), $teamEntity);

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
    ): Response {
        $this->denyAccessUnlessGranted(PermissionEnum::TEAM_DELETE->value, $teamEntity);
        if ($teamEntity->isDeactivated) {
            throw $this->createNotFoundException('Team not found.');
        }
        if (!$this->getUser() instanceof UserEntity) {
            throw $this->createAccessDeniedException('You must be logged in to delete a team.');
        }

        $teamView = $this->teamService->getViewData($teamEntity, false);
        if ($teamView->hasMatches) {
            return $this->redirectToRoute('app_team_deactivate', ['id' => $teamEntity->id]);
        }

        $form = $this->createForm(TeamDeleteType::class, $teamEntity);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->teamService->deleteTeam($this->getUser(), $teamEntity);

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
            $this->teamService->joinTeam($user, $teamEntity);

            return $this->redirectToRoute('app_team_show', ['id' => $teamEntity->id]);
        }

        return $this->render('pages/team/join.html.twig', [
            'form' => $form,
            'team' => $this->teamService->getViewData($teamEntity, false),
        ]);
    }

    #[Route('/teams/{id}/leave', name: 'app_team_leave', methods: ['GET', 'POST'])]
    public function leave(
        Request $request,
        TeamEntity $teamEntity,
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
            $this->teamService->leaveTeam($user, $teamEntity);

            return $this->redirectToRoute('app_team_list');
        }

        return $this->render('pages/team/leave.html.twig', [
            'form' => $form,
            'team' => $this->teamService->getViewData($teamEntity, false),
        ]);
    }

    #[Route('/teams/{id}/reactivate', name: 'app_team_reactivate', methods: ['GET', 'POST'])]
    public function reactivate(
        Request $request,
        TeamEntity $teamEntity,
    ): Response {
        $this->denyAccessUnlessGranted(PermissionEnum::TEAM_REACTIVATE->value, $teamEntity);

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

            $this->teamService->reactivateTeam($user, $team, $owner);

            return $this->redirectToRoute('app_team_show', ['id' => $team->id]);
        }

        return $this->render('pages/team/reactivate.html.twig', [
            'form' => $form,
        ]);
    }

    #[Route('/teams/invitations', name: 'app_team_invitation_list')]
    public function invitationList(): Response
    {
        $user = $this->getUser();
        if (!$user instanceof UserEntity) {
            throw $this->createAccessDeniedException('You must be logged in.');
        }

        $receivedInvitations = $this->teamInvitationRepository->findPendingInvitationsForUser($user);
        $sentInvitations = [];

        // If a user owns a team, show sent invitations
        if ($user->team && $user->team->owner?->id === $user->id) {
            $sentInvitations = $this->teamInvitationRepository->findPendingInvitationsForTeam($user->team);
        }

        return $this->render('pages/team/invitation/list.html.twig', [
            'receivedInvitations' => $receivedInvitations,
            'sentInvitations' => $sentInvitations,
        ]);
    }

    #[Route('/teams/invitations/{id}/accept', name: 'app_team_invitation_accept', methods: ['POST'])]
    public function acceptInvitation(
        TeamInvitationEntity $invitation,
    ): Response {
        $user = $this->getUser();
        if (!$user instanceof UserEntity) {
            throw $this->createAccessDeniedException('You must be logged in.');
        }

        $this->messageBus->dispatch(
            new AcceptTeamInvitationMessage(
                invitationId: $invitation->id,
                userId: $user->id,
            )
        );

        $this->addFlash('success', 'Processing your request...');

        return $this->redirectToRoute('app_team_invitation_list');
    }

    #[Route('/teams/invitations/{id}/decline', name: 'app_team_invitation_decline', methods: ['POST'])]
    public function declineInvitation(
        TeamInvitationEntity $invitation,
    ): Response {
        $user = $this->getUser();
        if (!$user instanceof UserEntity) {
            throw $this->createAccessDeniedException('You must be logged in.');
        }

        $this->messageBus->dispatch(
            new DeclineTeamInvitationMessage(
                invitationId: $invitation->id,
                userId: $user->id,
            )
        );

        $this->addFlash('success', 'Processing your request...');

        return $this->redirectToRoute('app_team_invitation_list');
    }

    #[Route('/teams/invitations/{id}/revoke', name: 'app_team_invitation_revoke', methods: ['POST'])]
    public function revokeInvitation(
        TeamInvitationEntity $invitation,
    ): Response {
        $user = $this->getUser();
        if (!$user instanceof UserEntity) {
            throw $this->createAccessDeniedException('You must be logged in.');
        }

        $this->messageBus->dispatch(
            new RevokeTeamInvitationMessage(
                invitationId: $invitation->id,
                revokerId: $user->id,
            )
        );

        return $this->redirectToRoute('app_team_invitation_list');
    }
}
