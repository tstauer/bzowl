<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\TeamEntity;
use App\Entity\TeamInvitationEntity;
use App\Entity\UserEntity;
use App\Enum\InvitationStatusEnum;
use App\Enum\PermissionEnum;
use App\Form\Type\TeamCreateType;
use App\Form\Type\TeamDeleteType;
use App\Form\Type\TeamEditType;
use App\Form\Type\TeamJoinType;
use App\Form\Type\TeamLeaveType;
use App\Form\Type\TeamMemberRemoveType;
use App\Form\Type\TeamReactivateCaptainType;
use App\Message\AcceptTeamInvitationMessage;
use App\Message\DeclineTeamInvitationMessage;
use App\Message\RevokeTeamInvitationMessage;
use App\Enum\LedgerRowsEnum;
use App\Enum\TeamMatchSortEnum;
use App\Enum\TeamStatusEnum;
use App\Repository\MessageRepository;
use App\Repository\TeamInvitationRepository;
use App\Repository\UserRepository;
use App\Service\ActivityScore;
use App\Service\DroppedPictureFinder;
use App\Service\TeamFormService;
use App\Service\TeamDeactivationService;
use App\Service\TeamDescriptionRenderer;
use App\Service\TeamService;
use App\Service\AvatarManager;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\Exception\UnrecoverableExceptionInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authorization\Voter\AuthenticatedVoter;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

final class TeamController extends AbstractController
{
    /** The ids of the frames the per-viewer fragments answer (the frame contract). */
    public const string ACTIONS_FRAME = 'team-actions';
    public const string INVITATIONS_FRAME = 'team-invitations';
    // Also the anchor the invitation's message links to (…/show#invitation).
    public const string INVITATION_NOTICE_FRAME = 'invitation';
    public const string MEMBER_REMOVED_FRAME = 'member-removed';

    /** How long the team page still says why an invitation ended. */
    private const int ENDED_INVITATION_DAYS = 30;

    /** As the description field's maxlength (TeamEditType). */
    private const int DESCRIPTION_MAX_LENGTH = 5000;

    /** How long a reload still says who was removed (the user, 2026-11-14). */
    private const int MEMBER_REMOVED_MINUTES = 15;

    public function __construct(
        private readonly MessageBusInterface $messageBus,
        private readonly TeamService $teamService,
        private readonly TeamDeactivationService $teamDeactivationService,
        private readonly TeamInvitationRepository $teamInvitationRepository,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** The team list's Active tab: teams that played or were founded recently, ranked. */
    #[Route('/teams', name: 'app_team_list')]
    #[IsGranted(PermissionEnum::TEAM_VIEW->value)]
    public function list(): Response
    {
        return $this->renderTeamList(TeamStatusEnum::ACTIVE);
    }

    /** The Inactive tab: the other teams, not ranked, most recent match first. */
    #[Route('/teams/inactive', name: 'app_team_list_inactive')]
    #[IsGranted(PermissionEnum::TEAM_VIEW->value)]
    public function listInactive(): Response
    {
        return $this->renderTeamList(TeamStatusEnum::INACTIVE);
    }

    /** The Active or the Inactive tab; deactivated teams have their own list (listDeactivated()). */
    private function renderTeamList(TeamStatusEnum $tab): Response
    {
        return $this->render('pages/team/list.html.twig', [
            'tab' => $tab->value,
            'teams' => $this->teamService->getListViewData(),
            'activityDays' => ActivityScore::recentDays(),
            'activityMinutes' => ActivityScore::BASELINE_MINUTES,
            'canCreateTeam' => $this->isGranted(PermissionEnum::TEAM_CREATE->value),
            // Linked under the Inactive tab only.
            'deactivatedCount' => $tab === TeamStatusEnum::INACTIVE ? $this->teamService->countDeactivatedTeams() : 0,
        ]);
    }

    /**
     * Deactivated teams, one public page for every viewer; an admin
     * reactivates each from its page (reactivateTeam()).
     */
    #[Route('/teams/deactivated', name: 'app_team_list_deactivated')]
    #[IsGranted(PermissionEnum::TEAM_VIEW->value)]
    public function listDeactivated(): Response
    {
        return $this->render('pages/team/list_deactivated.html.twig', [
            'teams' => $this->teamService->getDeactivatedListViewData(),
        ]);
    }

    /**
     * The team page is the same for every viewer: the actions and the pending
     * invitations load in lazy frames (actions(), invitations()). The match
     * list sorts and pages through query parameters, so it works without
     * JavaScript too.
     */
    #[Route('/teams/{id}/show', name: 'app_team_show')]
    #[IsGranted(PermissionEnum::TEAM_VIEW->value, subject: 'teamEntity')]
    public function show(
        TeamEntity $teamEntity,
        TeamFormService $teamFormService,
        #[MapQueryParameter] string $sort = TeamMatchSortEnum::NUMBER_DESC->value,
        #[MapQueryParameter] int $page = 1,
        #[MapQueryParameter('ledger_rows')] ?string $ledgerRows = null,
        #[MapQueryParameter('ledger_page')] int $ledgerPage = 1,
        #[MapQueryParameter(options: ['min_range' => 1])] ?int $removed = null,
    ): Response {
        // A deactivated team's page stays readable: match lists and tables link to it.
        $teamPage = $teamFormService->getTeamPageViewData(
            $teamEntity,
            TeamMatchSortEnum::tryFrom($sort) ?? TeamMatchSortEnum::NUMBER_DESC,
            $page,
            LedgerRowsEnum::fromQuery($ledgerRows),
            $ledgerPage,
        );
        if ($teamPage === null) {
            throw $this->createNotFoundException(sprintf('Match list page %d or rating list page %d does not exist.', $page, $ledgerPage));
        }

        return $this->render('pages/team/show.html.twig', [
            'team' => $this->teamService->getViewData($teamEntity, true),
            'teamPage' => $teamPage,
            'actionsFrameId' => self::ACTIONS_FRAME,
            'invitationsFrameId' => self::INVITATIONS_FRAME,
            'invitationNoticeFrameId' => self::INVITATION_NOTICE_FRAME,
            'memberRemovedFrameId' => self::MEMBER_REMOVED_FRAME,
            // Only a hint from the redirect after a removal; the frame checks it.
            'removedMemberId' => $removed,
        ]);
    }

    /**
     * The viewer's actions on the team page, for the lazy frame in its head:
     * join, leave, edit, message, and deactivate or delete. The root also
     * says who the viewer is and whether they may remove members, so the
     * page can mark "You" in the roster and show the Remove buttons
     * (team_viewer_controller.js).
     */
    #[Route('/teams/{id}/actions', name: 'app_team_actions', methods: ['GET'])]
    #[IsGranted(AuthenticatedVoter::IS_AUTHENTICATED)]
    #[IsGranted(PermissionEnum::TEAM_VIEW->value, subject: 'teamEntity')]
    public function actions(TeamEntity $teamEntity, #[CurrentUser] UserEntity $user): Response
    {
        if ($teamEntity->isDeactivated) {
            // Only an admin can do anything with it: reactivate it.
            $response = $this->render('pages/team/_actions_deactivated.html.twig', [
                'frameId' => self::ACTIONS_FRAME,
                'team' => $teamEntity,
                'viewerId' => $user->id,
                'canReactivate' => $this->isGranted(PermissionEnum::TEAM_REACTIVATE->value),
            ]);
            $response->setPrivate();

            return $response;
        }

        // "Message the team" opens the form with this team already chosen;
        // a team without members would reach nobody.
        $canMessage = !$teamEntity->members->isEmpty()
            && $this->isGranted(PermissionEnum::MESSAGE_CREATE->value);

        $response = $this->render('pages/team/_actions.html.twig', [
            'frameId' => self::ACTIONS_FRAME,
            'team' => $this->teamService->getViewData($teamEntity, false),
            'viewerId' => $user->id,
            'canJoin' => $this->isGranted(PermissionEnum::TEAM_JOIN->value, $teamEntity),
            'canLeave' => $this->isGranted(PermissionEnum::TEAM_LEAVE->value, $teamEntity),
            'canMessage' => $canMessage,
            // The invitations' own frame cannot say it when it fails to load.
            'canViewInvitations' => $this->isGranted(PermissionEnum::TEAM_INVITATION_VIEW->value, $teamEntity),
        ]);

        // Per viewer: never stored by a shared cache.
        $response->setPrivate();

        return $response;
    }

    /**
     * The pending invitations of a team, for the lazy frame beside the
     * statistics. Members, the captain, and admins see them; for anyone else
     * the frame comes back empty and the section stays hidden.
     */
    #[Route('/teams/{id}/invitations', name: 'app_team_invitations', methods: ['GET'])]
    #[IsGranted(AuthenticatedVoter::IS_AUTHENTICATED)]
    #[IsGranted(PermissionEnum::TEAM_VIEW->value, subject: 'teamEntity')]
    public function invitations(TeamEntity $teamEntity): Response
    {
        if ($teamEntity->isDeactivated) {
            throw $this->createNotFoundException('Team not found.');
        }

        $canView = $this->isGranted(PermissionEnum::TEAM_INVITATION_VIEW->value, $teamEntity);
        $user = $this->getUser();

        $response = $this->render('pages/team/_invitations.html.twig', [
            'frameId' => self::INVITATIONS_FRAME,
            'teamName' => $teamEntity->name,
            'canView' => $canView,
            // "Invite to team" on a player's page invites to the viewer's own
            // team, so the way to invite is shown on that team only.
            'canInvite' => $user instanceof UserEntity
                && $user->team?->id === $teamEntity->id
                && $this->isGranted(PermissionEnum::TEAM_INVITE_CREATE->value, $teamEntity),
            'pendingInvitations' => $canView ? $this->teamInvitationRepository->findPendingInvitationsForTeam($teamEntity) : [],
        ]);

        // Per viewer: never stored by a shared cache.
        $response->setPrivate();

        return $response;
    }

    /**
     * The invitation to the viewer, for the frame right under the team page's
     * head: who invited and until when, Accept and Decline; on a team the way
     * off it instead of Accept; for an invitation that ended, why. Anyone
     * else gets an empty frame (the user, 2026-11-06).
     */
    #[Route('/teams/{id}/invitation-notice', name: 'app_team_invitation_notice', methods: ['GET'])]
    #[IsGranted(AuthenticatedVoter::IS_AUTHENTICATED)]
    #[IsGranted(PermissionEnum::TEAM_VIEW->value, subject: 'teamEntity')]
    public function invitationNotice(TeamEntity $teamEntity, #[CurrentUser] UserEntity $user): Response
    {
        if ($teamEntity->isDeactivated) {
            throw $this->createNotFoundException('Team not found.');
        }

        $invitation = $this->teamInvitationRepository->findPendingInvitation($teamEntity, $user);
        $ended = null;
        if ($invitation === null) {
            $latest = $this->teamInvitationRepository->findLatestInvitation($teamEntity, $user);
            $ended = match ($latest?->status) {
                InvitationStatusEnum::ACCEPTED => 'accepted',
                InvitationStatusEnum::DECLINED => 'declined',
                InvitationStatusEnum::REVOKED => 'withdrawn',
                InvitationStatusEnum::PENDING => 'expired',
                default => null,
            };
            // The reason shows for a while, then the page is quiet (the user, 2026-11-07).
            $endedAt = $latest?->respondedAt ?? $latest?->expiresAt;
            if ($endedAt !== null && $endedAt < new DateTimeImmutable(sprintf('-%d days', self::ENDED_INVITATION_DAYS))) {
                $ended = null;
            }
            $invitation = $ended !== null ? $latest : null;
        }

        $response = $this->render('pages/team/_invitation_notice.html.twig', [
            'frameId' => self::INVITATION_NOTICE_FRAME,
            'invitation' => $invitation,
            'ended' => $ended,
            'canAccept' => $ended === null && $invitation !== null
                && $this->isGranted(PermissionEnum::TEAM_INVITATION_ACCEPT->value, $invitation),
            'hint' => $ended === null && $invitation !== null ? $this->teamService->getInvitationAcceptHint($user) : null,
        ]);

        // Per viewer: never stored by a shared cache.
        $response->setPrivate();

        return $response;
    }

    /**
     * After removing a member, for the frame right under the team page's head:
     * who was removed, that the website told them in the remover's name, and
     * the way back. Worked out from that message, for 15 minutes after it was
     * sent; anyone else, or a member back on the team, gets an empty frame.
     */
    #[Route('/teams/{id}/member-removed-notice', name: 'app_team_member_removed_notice', methods: ['GET'])]
    #[IsGranted(AuthenticatedVoter::IS_AUTHENTICATED)]
    #[IsGranted(PermissionEnum::TEAM_VIEW->value, subject: 'teamEntity')]
    public function memberRemovedNotice(
        TeamEntity $teamEntity,
        #[CurrentUser] UserEntity $user,
        UserRepository $userRepository,
        MessageRepository $messageRepository,
        #[MapQueryParameter(options: ['min_range' => 1])] int $removed = 0,
    ): Response {
        if ($teamEntity->isDeactivated) {
            throw $this->createNotFoundException('Team not found.');
        }

        // Only who may remove this team's members: the same hint on another team says nothing.
        $member = $this->isGranted(PermissionEnum::TEAM_CAPTAIN_REMOVE_MEMBER->value, $teamEntity) ? $userRepository->find($removed) : null;
        $message = $member !== null && !$member->isMember($teamEntity)
            ? $messageRepository->findLatestNoticeTo($user, $member, new DateTimeImmutable(sprintf('-%d minutes', self::MEMBER_REMOVED_MINUTES)))
            : null;

        $response = $this->render('pages/team/_member_removed_notice.html.twig', [
            'frameId' => self::MEMBER_REMOVED_FRAME,
            'team' => $teamEntity,
            'member' => $message !== null ? $member : null,
            'message' => $message,
            // The link only while the remover still has their copy.
            'messageLinked' => $message !== null && $this->isGranted(PermissionEnum::MESSAGE_VIEW->value, $message),
        ]);

        // Per viewer: never stored by a shared cache.
        $response->setPrivate();

        return $response;
    }

    #[Route('/teams/create', name: 'app_team_create')]
    public function create(
        Request $request,
        #[CurrentUser] UserEntity $user,
        AvatarManager $avatarManager,
    ): Response {
        $teamEntity = new TeamEntity($user);
        $this->denyAccessUnlessGranted(PermissionEnum::TEAM_CREATE->value, $teamEntity);

        $form = $this->createForm(TeamCreateType::class, $teamEntity);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $avatarFile = $form->get('avatar')->getData();
            if ($avatarFile) {
                $avatarManager->uploadAvatar($avatarFile, $teamEntity);
            }

            $this->teamService->createTeam($user, $teamEntity);

            return $this->redirectToRoute('app_team_show', ['id' => $teamEntity->id]);
        }

        return $this->render('pages/team/create.html.twig', [
            'form' => $form,
        ]);
    }

    #[Route('/teams/{id}/edit', name: 'app_team_edit')]
    #[IsGranted(PermissionEnum::TEAM_CAPTAIN_EDIT->value, subject: 'teamEntity')]
    public function edit(
        Request $request,
        TeamEntity $teamEntity,
        #[CurrentUser] UserEntity $user,
        AvatarManager $avatarManager,
    ): Response {
        if ($teamEntity->isDeactivated) {
            throw $this->createNotFoundException('Team not found.');
        }

        // the form maps a new captain onto the team, remember the current one
        $previousCaptain = $teamEntity->owner;
        // and a refused name: the title and the breadcrumb keep the team's own
        $name = $teamEntity->name;

        $form = $this->createForm(TeamEditType::class, $teamEntity);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            if ($form->get('removeAvatar')->getData() === true) {
                $avatarManager->removeAvatar($teamEntity);
            }

            $avatarFile = $form->get('avatar')->getData();
            if ($avatarFile) {
                $avatarManager->uploadAvatar($avatarFile, $teamEntity);
            }

            $this->teamService->updateTeam($user, $form->getData(), $previousCaptain);

            return $this->redirectToRoute('app_team_show', ['id' => $teamEntity->id]);
        }

        return $this->render('pages/team/edit.html.twig', [
            'form' => $form,
            'name' => $name,
            // With the members: each says whether this viewer may remove them.
            'team' => $this->teamService->getViewData($teamEntity, true),
        ]);
    }

    /**
     * The Edit page's preview of the description: the text rendered as saving
     * renders it (TeamDescriptionRenderer), asked by description_preview_controller.js
     * after a pause in typing. Nothing is saved.
     */
    #[Route('/teams/{id}/description-preview', name: 'app_team_description_preview', methods: ['POST'])]
    #[IsGranted(PermissionEnum::TEAM_CAPTAIN_EDIT->value, subject: 'teamEntity')]
    public function descriptionPreview(
        Request $request,
        TeamEntity $teamEntity,
        TeamDescriptionRenderer $renderer,
        DroppedPictureFinder $pictureFinder,
    ): Response
    {
        // No more than the field takes (TeamEditType), so nobody renders a book.
        $text = mb_substr($request->request->getString('text'), 0, self::DESCRIPTION_MAX_LENGTH);

        $response = $this->render('pages/team/_description_preview.html.twig', [
            'html' => $renderer->render($text),
            'droppedPictures' => $pictureFinder->find($text),
        ]);
        $response->setPrivate();

        return $response;
    }

    #[Route('/teams/{id}/deactivate', name: 'app_team_deactivate')]
    #[IsGranted(PermissionEnum::TEAM_CAPTAIN_DEACTIVATE->value, subject: 'teamEntity')]
    public function deactivate(
        Request $request,
        TeamEntity $teamEntity,
        #[CurrentUser] UserEntity $user,
    ): Response {
        if ($teamEntity->isDeactivated) {
            throw $this->createNotFoundException('Team not found.');
        }

        $teamView = $this->teamService->getViewData($teamEntity, false);
        if (!$teamView->hasMatches) {
            return $this->redirectToRoute('app_team_delete', ['id' => $teamEntity->id]);
        }

        $form = $this->createForm(TeamDeleteType::class, $teamEntity);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->teamService->deactivateTeam($user, $teamEntity);

            return $this->redirectToRoute('app_team_list');
        }

        return $this->render('pages/team/deactivate.html.twig', [
            'form' => $form,
            'team' => $teamView,
            'effects' => $this->teamDeactivationService->getViewData($teamEntity),
        ]);
    }

    #[Route('/teams/{id}/delete', name: 'app_team_delete')]
    #[IsGranted(PermissionEnum::TEAM_CAPTAIN_DELETE->value, subject: 'teamEntity')]
    public function delete(
        Request $request,
        TeamEntity $teamEntity,
        #[CurrentUser] UserEntity $user,
        AvatarManager $avatarManager,
    ): Response {
        if ($teamEntity->isDeactivated) {
            throw $this->createNotFoundException('Team not found.');
        }

        $teamView = $this->teamService->getViewData($teamEntity, false);
        if ($teamView->hasMatches) {
            return $this->redirectToRoute('app_team_deactivate', ['id' => $teamEntity->id]);
        }

        $form = $this->createForm(TeamDeleteType::class, $teamEntity);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->teamService->deleteTeam($user, $teamEntity);
            // Only once the team is gone: a refused deletion keeps its picture.
            $avatarManager->removeAvatar($teamEntity);

            return $this->redirectToRoute('app_team_list');
        }

        return $this->render('pages/team/delete.html.twig', [
            'form' => $form,
            'team' => $teamView,
            'effects' => $this->teamDeactivationService->getViewData($teamEntity),
        ]);
    }

    #[Route('/teams/{id}/join', name: 'app_team_join', methods: ['GET', 'POST'])]
    #[IsGranted(PermissionEnum::TEAM_JOIN->value, subject: 'teamEntity')]
    public function join(
        Request $request,
        TeamEntity $teamEntity,
        #[CurrentUser] UserEntity $user,
    ): Response {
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
    #[IsGranted(PermissionEnum::TEAM_LEAVE->value, subject: 'teamEntity')]
    public function leave(
        Request $request,
        TeamEntity $teamEntity,
        #[CurrentUser] UserEntity $user,
    ): Response {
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

    #[Route('/teams/{id}/members/{memberId}/remove', name: 'app_team_member_remove', methods: ['GET', 'POST'])]
    #[IsGranted(PermissionEnum::TEAM_CAPTAIN_REMOVE_MEMBER->value, subject: 'teamEntity')]
    public function removeMember(
        Request $request,
        TeamEntity $teamEntity,
        #[MapEntity(id: 'memberId')] UserEntity $member,
        #[CurrentUser] UserEntity $user,
    ): Response {
        // the captain stays, and only this team's roster can be edited here
        if ($teamEntity->isDeactivated || !$member->isMember($teamEntity) || $member->isTeamOwner($teamEntity)) {
            throw $this->createNotFoundException('Team member not found.');
        }

        $form = $this->createForm(TeamMemberRemoveType::class, $teamEntity);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->teamService->removeMember($user, $teamEntity, $member);

            // The team page's frame says who was removed (memberRemovedNotice()).
            return $this->redirectToRoute('app_team_show', ['id' => $teamEntity->id, 'removed' => $member->id]);
        }

        return $this->render('pages/team/member_remove.html.twig', [
            'form' => $form,
            'team' => $this->teamService->getViewData($teamEntity, false),
            'member' => $member,
        ]);
    }

    /**
     * Reactivating one team, from its page (design/daylight team-reactivate):
     * an admin chooses its new captain among the players without a team.
     */
    #[Route('/teams/{id}/reactivate', name: 'app_team_reactivate_team', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[IsGranted(PermissionEnum::TEAM_REACTIVATE->value)]
    public function reactivateTeam(
        Request $request,
        TeamEntity $teamEntity,
        #[CurrentUser] UserEntity $user,
        UserRepository $userRepository,
        TranslatorInterface $translator,
    ): Response {
        if (!$teamEntity->isDeactivated) {
            throw $this->createNotFoundException('Only a deactivated team can be reactivated.');
        }

        $form = $this->createForm(TeamReactivateCaptainType::class, null, [
            'captain_hint' => $translator->trans('team.help.teamless_captain', ['count' => $userRepository->countActiveTeamless()]),
        ]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $captain = $form->get('captain')->getData();
            if (!$captain instanceof UserEntity) {
                throw $this->createNotFoundException('No captain chosen.');
            }
            $this->teamService->reactivateTeam($user, $teamEntity, $captain);

            return $this->redirectToRoute('app_team_show', ['id' => $teamEntity->id]);
        }

        return $this->render('pages/team/reactivate_team.html.twig', [
            'form' => $form,
            'team' => $teamEntity,
        ]);
    }

    #[Route('/teams/invitations', name: 'app_team_invitation_list')]
    #[IsGranted(AuthenticatedVoter::IS_AUTHENTICATED)]
    public function invitationList(
        #[CurrentUser] UserEntity $user,
    ): Response {
        // A captain sees what the team sent on the team page.
        return $this->render('pages/team/invitation/list.html.twig', [
            'receivedInvitations' => $this->teamInvitationRepository->findPendingInvitationsForUser($user),
        ]);
    }

    /**
     * Accept asks first, on its own page, as deactivating a team does (the
     * user, 2026-11-06). Runs at once (messenger routing: sync), so the team
     * page the player lands on shows them on the roster.
     */
    #[Route('/teams/invitations/{id}/accept', name: 'app_team_invitation_accept', methods: ['GET', 'POST'])]
    #[IsGranted(AuthenticatedVoter::IS_AUTHENTICATED)]
    // The stateless token id that every form uses (config/packages/csrf.yaml).
    #[IsCsrfTokenValid('submit', methods: ['POST'])]
    public function acceptInvitation(
        Request $request,
        TeamInvitationEntity $invitation,
        #[CurrentUser] UserEntity $user,
    ): Response {
        $ended = $this->answerEnded($invitation, $user);
        if ($ended !== null) {
            return $ended;
        }
        $this->denyAccessUnlessGranted(PermissionEnum::TEAM_INVITATION_ACCEPT->value, $invitation);

        if ($request->isMethod('POST')) {
            $this->answer(new AcceptTeamInvitationMessage(invitationId: $invitation->id, userId: $user->id));

            return $this->redirectToRoute('app_team_show', ['id' => $invitation->team->id]);
        }

        $others = array_values(array_filter(
            $this->teamInvitationRepository->findPendingInvitationsForUser($user),
            static fn(TeamInvitationEntity $other): bool => $other->id !== $invitation->id,
        ));

        return $this->render('pages/team/invitation/answer.html.twig', [
            'invitation' => $invitation,
            'action' => 'accept',
            'others' => $others,
        ]);
    }

    /**
     * Decline asks first, on its own page, as deleting or deactivating a team
     * does (the user, 2026-11-06). Runs at once, so the team page shows
     * "You declined this invitation." in its place.
     */
    #[Route('/teams/invitations/{id}/decline', name: 'app_team_invitation_decline', methods: ['GET', 'POST'])]
    #[IsGranted(AuthenticatedVoter::IS_AUTHENTICATED)]
    #[IsCsrfTokenValid('submit', methods: ['POST'])]
    public function declineInvitation(
        Request $request,
        TeamInvitationEntity $invitation,
        #[CurrentUser] UserEntity $user,
    ): Response {
        $ended = $this->answerEnded($invitation, $user);
        if ($ended !== null) {
            return $ended;
        }
        $this->denyAccessUnlessGranted(PermissionEnum::TEAM_INVITATION_DECLINE->value, $invitation);

        if ($request->isMethod('POST')) {
            $this->answer(new DeclineTeamInvitationMessage(invitationId: $invitation->id, userId: $user->id));

            return $this->redirectToRoute('app_team_show', ['id' => $invitation->team->id]);
        }

        return $this->render('pages/team/invitation/answer.html.twig', [
            'invitation' => $invitation,
            'action' => 'decline',
            'others' => [],
        ]);
    }

    /**
     * An old link to Accept or Decline: the team page says why the invitation
     * ended, at #invitation. Nobody can answer a deactivated team's. Anyone
     * but the invited player gets "not found", so an id tells them nothing.
     */
    private function answerEnded(TeamInvitationEntity $invitation, UserEntity $user): ?Response
    {
        if ($invitation->invitedUser->id !== $user->id || $invitation->team->isDeactivated) {
            throw $this->createNotFoundException('Team not found.');
        }
        if ($invitation->isPending()) {
            return null;
        }

        return $this->redirectToRoute('app_team_show', ['id' => $invitation->team->id, '_fragment' => self::INVITATION_NOTICE_FRAME]);
    }

    /**
     * Handles the answer at once. A refusal the handler finds under the lock
     * (joined another team, answered in another tab) leaves the invitation
     * as it is; the team page then shows its state.
     */
    private function answer(object $message): void
    {
        try {
            $this->messageBus->dispatch($message);
        } catch (HandlerFailedException $exception) {
            $refusals = $exception->getWrappedExceptions(UnrecoverableExceptionInterface::class);
            if (\count($refusals) !== \count($exception->getWrappedExceptions())) {
                throw $exception;
            }
            // Logged: a refusal the voter should have caught shows up here.
            foreach ($refusals as $refusal) {
                $this->logger->notice('Invitation answer refused: {reason}', ['reason' => $refusal->getMessage(), 'exception' => $refusal]);
            }
        }
    }

    #[Route('/teams/invitations/{id}/revoke', name: 'app_team_invitation_revoke', methods: ['POST'])]
    #[IsGranted(PermissionEnum::TEAM_INVITATION_REVOKE->value, subject: 'invitation')]
    #[IsCsrfTokenValid('submit')]
    public function revokeInvitation(
        TeamInvitationEntity $invitation,
        #[CurrentUser] UserEntity $user,
    ): Response {
        $this->messageBus->dispatch(
            new RevokeTeamInvitationMessage(
                invitationId: $invitation->id,
                revokerId: $user->id,
            )
        );

        // Back to the team page, whose box listed it (the sent list is gone).
        return $this->redirectToRoute('app_team_show', ['id' => $invitation->team->id]);
    }
}
