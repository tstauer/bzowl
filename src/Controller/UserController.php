<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\PlayerSearch;
use App\Entity\TeamInvitationEntity;
use App\Entity\UserEntity;
use App\Enum\PlayerGroupEnum;
use App\Service\ActivityScore;
use App\Service\TeamFormService;
use App\Enum\TeamMatchSortEnum;
use App\Enum\PermissionEnum;
use App\Enum\PlayerSortEnum;
use App\Enum\UserStatusEnum;
use App\Form\Type\UserDeleteType;
use App\Form\Type\UserEditType;
use App\Message\InviteUserToTeamMessage;
use App\Repository\MessageRepository;
use App\Repository\TeamInvitationRepository;
use App\Repository\TeamRepository;
use App\Service\AvatarManager;
use App\Service\OnlineNowService;
use App\Service\TeamInvitationGuard;
use App\Repository\UserBanRepository;
use App\Service\UserBanService;
use App\Service\UserService;
use DateTimeImmutable;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authorization\Voter\AuthenticatedVoter;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class UserController extends AbstractController
{
    /** The frame on the player's page that follows an invitation (invitationNotice()). */
    public const string INVITATION_FRAME = 'invitation-sending';
    /** Until then it says the invitation is on its way, then that it takes longer. */
    public const int INVITATION_LATE_SECONDS = 120;
    /** How long after the press the page still says anything. */
    public const int INVITATION_NOTICE_SECONDS = 900;
    /** The hint's fields; UriSigner adds its signature as "_hash". */
    private const array INVITATION_HINT = ['_hash', 'at', 'by', 'invited'];

    public function __construct(
        private readonly UserService $userService,
    ) {}

    #[Route('/users', name: 'app_user_list')]
    #[IsGranted(PermissionEnum::USER_VIEW->value)]
    public function list(
        #[MapQueryParameter] int $page = 1,
        // An unknown order shows the first one instead of an error.
        #[MapQueryParameter] string $sort = '',
        #[MapQueryParameter] string $q = '',
        #[MapQueryParameter] string $show = '',
    ): Response {
        $order = PlayerSortEnum::tryFrom($sort) ?? PlayerSortEnum::getDefault();
        $search = new PlayerSearch($q, PlayerGroupEnum::tryFrom($show) ?? PlayerGroupEnum::ALL);
        $list = $this->userService->getListPage($page, $order, $search);
        if ($list === null) {
            throw $this->createNotFoundException(sprintf('Player list page %d does not exist.', $page));
        }

        return $this->render('pages/user/list.html.twig', [
            'activeUsers' => $list->items,
            'pagination' => $list->pagination,
            'sort' => $order,
            'search' => $search,
            // "Online now" heads the whole list, so only its first page shows
            // it; its list loads after the page (online()).
            'showOnline' => $page === 1 && !$search->isActive(),
            'activityDays' => ActivityScore::recentDays(),
            'activityMinutes' => ActivityScore::BASELINE_MINUTES,
        ]);
    }

    /**
     * "Online now" for the player list's frame: nothing in it names the viewer,
     * so the browser adds what is theirs (design/daylight README "Online now:
     * while it loads"). It differs only by whether the viewer may see the
     * game servers, which members only do (the user, 2026-12-11).
     */
    #[Route('/users/online', name: 'app_user_online', methods: ['GET'])]
    #[IsGranted(PermissionEnum::USER_VIEW->value)]
    public function online(OnlineNowService $onlineNowService): Response
    {
        return $this->render('pages/user/_online.html.twig', [
            'onlineNow' => $onlineNowService->getViewData(
                new DateTimeImmutable(),
                $this->isGranted(PermissionEnum::SERVER_VIEW->value),
            ),
        ]);
    }

    #[Route('/users/{id}/show', name: 'app_user_show')]
    #[IsGranted(PermissionEnum::USER_VIEW->value, subject: 'userEntity')]
    public function show(
        UserEntity $userEntity,
        TeamInvitationRepository $invitationRepository,
        TeamFormService $teamFormService,
        UserBanService $banService,
        UserBanRepository $banRepository,
        Request $request,
        #[MapQueryParameter] string $sort = TeamMatchSortEnum::NUMBER_DESC->value,
        #[MapQueryParameter] int $page = 1,
    ): Response {
        // The match list sorts and pages through query parameters, as the team page's.
        $playerPage = $teamFormService->getPlayerPageViewData(
            (int) $userEntity->id,
            TeamMatchSortEnum::tryFrom($sort) ?? TeamMatchSortEnum::NUMBER_DESC,
            $page,
        );
        if ($playerPage === null) {
            throw $this->createNotFoundException(sprintf('Match list page %d does not exist.', $page));
        }

        $canEdit = $this->isGranted(PermissionEnum::USER_EDIT->value, $userEntity);
        $canDelete = $this->isGranted(PermissionEnum::USER_DELETE->value, $userEntity);
        $canViewAdminComments = $this->isGranted(PermissionEnum::USER_ADMIN_COMMENTS->value);
        $user = $this->userService->getProfileViewData($userEntity, $canViewAdminComments, new DateTimeImmutable());

        $currentUser = $this->getUser();
        $canInvite = $this->canInvite($userEntity, $invitationRepository);

        // "Send message" opens the form with this player already chosen; not
        // on one's own profile, and not for players who can no longer log in.
        $canMessage = $currentUser instanceof UserEntity
            && $currentUser->id !== $userEntity->id
            && $userEntity->status === UserStatusEnum::ACTIVE
            && $this->isGranted(PermissionEnum::MESSAGE_CREATE->value);

        // The running ban is public and the same for every viewer; the
        // history with the admins' names is for those who may ban.
        $canBan = $this->isGranted(PermissionEnum::USER_BAN->value, $userEntity);
        $runningBan = $banService->runningBan($userEntity);

        return $this->render('pages/user/show.html.twig', [
            'user' => $user,
            'runningBan' => $runningBan,
            'canBan' => $canBan,
            'banHistory' => $canBan ? $banRepository->findHistory($userEntity) : [],
            // Back from banning or lifting: said only while it is still true.
            'banDone' => $canBan ? match ($request->query->getString('ban')) {
                'placed' => $runningBan !== null ? 'placed' : null,
                'lifted' => $runningBan === null ? 'lifted' : null,
                default => null,
            } : null,
            'playerPage' => $playerPage,
            'canEdit' => $canEdit,
            'canDelete' => $canDelete,
            'canInvite' => $canInvite,
            'canMessage' => $canMessage,
            // Back after "Invite to team": the frame that follows it. Passed on
            // as it came, never judged here (a bad one never stops the page);
            // the frame checks the signature, so this page depends on its
            // address only.
            'invitationFrameId' => self::INVITATION_FRAME,
            'invitationHint' => $this->invitationHint($request),
        ]);
    }

    /** @return array<string, string>|null the four strings of the hint, or null when one is missing */
    private function invitationHint(Request $request): ?array
    {
        $hint = [];
        foreach (self::INVITATION_HINT as $name) {
            $value = $request->query->all()[$name] ?? null;
            if (!is_string($value) || $value === '') {
                return null;
            }
            $hint[$name] = $value;
        }

        return $hint;
    }

    /**
     * The status on the player's page after "Invite to team", which the worker
     * makes in the background: on its way, late, invited, or refused with the
     * reason (design/daylight "Invitations: while the invitation is on its
     * way"). Worked out from the database on every check, for the one who
     * pressed, from a signed hint (team, inviter, when); anything else gets
     * nothing to say, as a 200, so the page keeps its frame.
     */
    #[Route('/users/{id}/invitation-notice', name: 'app_user_invitation_notice', methods: ['GET'])]
    #[IsGranted(AuthenticatedVoter::IS_AUTHENTICATED)]
    public function invitationNotice(
        UserEntity $player,
        Request $request,
        #[CurrentUser] UserEntity $viewer,
        UriSigner $uriSigner,
        ClockInterface $clock,
        TeamRepository $teamRepository,
        TeamInvitationRepository $invitationRepository,
        MessageRepository $messageRepository,
        TeamInvitationGuard $guard,
        #[MapQueryParameter] int $invited = 0,
        #[MapQueryParameter] int $by = 0,
        #[MapQueryParameter] int $at = 0,
    ): Response {
        $view = ['frameId' => self::INVITATION_FRAME, 'state' => 'none', 'player' => $player];
        $age = $clock->now()->getTimestamp() - $at;
        // Not checkRequest(): behind a proxy the scheme and host may differ.
        $team = $uriSigner->check($request->getRequestUri()) && $by === $viewer->id && $age < self::INVITATION_NOTICE_SECONDS
            ? $teamRepository->find($invited)
            : null;

        if ($team !== null && !$player->isMember($team)) {
            $view += ['team' => $team];
            $pending = $invitationRepository->findPendingInvitation($team, $player);
            $latest = $pending ?? $invitationRepository->findLatestInvitation($team, $player);
            if ($pending !== null) {
                // A teammate may have invited them a moment earlier: then nothing went out from the viewer.
                $message = $pending->inviter->id === $viewer->id
                    ? $messageRepository->findLatestNoticeTo($viewer, $player, $pending->createdAt)
                    : null;
                $view = ['state' => 'sent', 'invitation' => $pending, 'message' => $message,
                    'messageLinked' => $message !== null && $this->isGranted(PermissionEnum::MESSAGE_VIEW->value, $message)] + $view;
            } elseif ($latest?->respondedAt !== null && $latest->respondedAt->getTimestamp() >= $at) {
                // Declined or withdrawn since the press: it went out, and is over.
                // One that ended before it is an earlier invitation.
            } elseif (($refusal = $guard->refusal($team, $player, $viewer)) !== null) {
                $view = ['state' => 'refused', 'refusal' => $refusal] + $view;
            } else {
                $view = ['state' => $age >= self::INVITATION_LATE_SECONDS ? 'late' : 'sending'] + $view;
            }
        }

        $response = $this->render('pages/user/_invitation_notice.html.twig', $view);
        // Per viewer, and every check asks the database again.
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }

    #[Route('/users/{id}/edit', name: 'app_user_edit')]
    #[IsGranted(PermissionEnum::USER_EDIT->value, subject: 'editedUser')]
    public function edit(
        Request $request,
        UserEntity $editedUser,
        #[CurrentUser] UserEntity $editorUser,
        AvatarManager $avatarManager,
    ): Response {
        // The form writes a refused name onto the player too; the breadcrumb keeps theirs.
        $username = $editedUser->username;
        $form = $this->createForm(UserEditType::class, $editedUser);

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            if ($form->get('removeAvatar')->getData() === true) {
                $avatarManager->removeAvatar($editedUser);
            } else {
                $avatarFile = $form->get('avatar')->getData();
                if ($avatarFile) {
                    $avatarManager->uploadAvatar($avatarFile, $editedUser);
                }
            }

            $this->userService->updateUser($editorUser, $form->getData());

            return $this->redirectToRoute('app_user_show', ['id' => $editedUser->id]);
        }

        return $this->render('pages/user/edit.html.twig', [
            'form' => $form,
            'username' => $username,
            'user' => $editedUser,
        ]);
    }

    #[Route('/users/{id}/delete', name: 'app_user_delete')]
    #[IsGranted(PermissionEnum::USER_DELETE->value, subject: 'userEntity')]
    public function delete(
        Request $request,
        UserEntity $userEntity,
        #[CurrentUser] UserEntity $editorUser,
    ): Response {
        if ($userEntity->isCaptainOfActiveTeam()) {
            return $this->render('pages/user/delete.html.twig', [
                'form' => null,
                'user' => $userEntity,
            ], new Response(status: $request->isMethod('POST') ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
        }

        $form = $this->createForm(UserDeleteType::class, $userEntity);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->userService->deleteUser($editorUser, $userEntity);

            return $this->redirectToRoute('app_user_list');
        }

        return $this->render('pages/user/delete.html.twig', [
            'form' => $form,
            'user' => $userEntity,
        ]);
    }

    /**
     * Anyone active may be invited, also a player on another team: they
     * accept only after leaving it (docs/domain/teams.md). Not one's own
     * teammates, not oneself, and not twice while an invitation is open.
     */
    /** The longest note an invitation carries (design/daylight page player-invite). */
    public const int INVITATION_NOTE_MAX = 500;

    private function canInvite(UserEntity $invitedUser, TeamInvitationRepository $invitationRepository): bool
    {
        $currentUser = $this->getUser();

        return $currentUser instanceof UserEntity
            && $currentUser->team !== null
            && $this->isGranted(PermissionEnum::TEAM_INVITE_CREATE->value, $currentUser->team)
            && $invitedUser->team?->id !== $currentUser->team->id
            && $invitedUser->status === UserStatusEnum::ACTIVE
            && $currentUser->id !== $invitedUser->id
            && !$invitationRepository->hasPendingInvitation($currentUser->team, $invitedUser);
    }

    /**
     * "Invite to team" asks first, as removing a member does (design/daylight
     * README "Player page: last seen, time zone, joined, invite"): what
     * happens, then the form that sends it (invite()).
     */
    #[Route('/users/{id}/invite', name: 'app_user_invite_ask', methods: ['GET'])]
    #[IsGranted(AuthenticatedVoter::IS_AUTHENTICATED)]
    public function inviteAsk(
        UserEntity $invitedUser,
        TeamInvitationRepository $invitationRepository,
        #[CurrentUser] UserEntity $currentUser,
        ClockInterface $clock,
    ): Response {
        if (!$this->canInvite($invitedUser, $invitationRepository)) {
            throw $this->createAccessDeniedException('You cannot invite this player.');
        }

        return $this->render('pages/user/invite.html.twig', [
            'player' => $invitedUser,
            'team' => $currentUser->team,
            'expiresAt' => $clock->now()->modify(sprintf('+%d days', TeamInvitationEntity::VALID_DAYS)),
            'validDays' => TeamInvitationEntity::VALID_DAYS,
            'noteMax' => self::INVITATION_NOTE_MAX,
        ]);
    }

    #[Route('/users/{id}/invite', name: 'app_user_invite', methods: ['POST'])]
    #[IsGranted(AuthenticatedVoter::IS_AUTHENTICATED)]
    // The stateless token id that every form uses (config/packages/csrf.yaml).
    #[IsCsrfTokenValid('submit')]
    public function invite(
        UserEntity $invitedUser,
        Request $request,
        MessageBusInterface $messageBus,
        #[CurrentUser] UserEntity $currentUser,
        UriSigner $uriSigner,
        ClockInterface $clock,
    ): Response {
        if (!$currentUser->team) {
            throw $this->createAccessDeniedException('You must be in a team to invite users.');
        }

        $this->denyAccessUnlessGranted(PermissionEnum::TEAM_INVITE_CREATE->value, $currentUser->team);

        // Dispatch message to bus (async processing)
        $messageBus->dispatch(new InviteUserToTeamMessage(
            teamId: $currentUser->team->id,
            invitedUserId: $invitedUser->id,
            inviterId: $currentUser->id,
            // As the field allows (inviteAsk()); a longer post is cut, not refused.
            note: mb_substr(trim($request->request->getString('note')), 0, self::INVITATION_NOTE_MAX),
        ));

        // The player's page follows it in a frame (invitationNotice()). The
        // hint is signed, or anyone could ask whether a team invited a player;
        // "at" is the server's, so "late" never trusts the browser's clock.
        $hint = ['at' => $clock->now()->getTimestamp(), 'by' => $currentUser->id, 'invited' => $currentUser->team->id];
        $signed = $uriSigner->sign($this->generateUrl('app_user_invitation_notice', ['id' => $invitedUser->id] + $hint));
        parse_str((string) parse_url($signed, PHP_URL_QUERY), $query);

        return $this->redirectToRoute('app_user_show', ['id' => $invitedUser->id, '_hash' => $query['_hash']] + $hint);
    }
}
