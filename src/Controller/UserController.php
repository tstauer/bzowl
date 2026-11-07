<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use App\Enum\UserStatusEnum;
use App\Form\Type\UserDeleteType;
use App\Form\Type\UserEditType;
use App\Message\InviteUserToTeamMessage;
use App\Repository\TeamInvitationRepository;
use App\Service\AvatarManager;
use App\Service\UserService;
use DateTimeImmutable;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authorization\Voter\AuthenticatedVoter;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class UserController extends AbstractController
{
    public function __construct(
        private readonly UserService $userService,
    ) {}

    #[Route('/users', name: 'app_user_list')]
    #[IsGranted(PermissionEnum::USER_VIEW->value)]
    public function list(
        #[MapQueryParameter] int $page = 1,
    ): Response {
        $list = $this->userService->getListPage($page);
        if ($list === null) {
            throw $this->createNotFoundException(sprintf('Player list page %d does not exist.', $page));
        }

        return $this->render('pages/user/list.html.twig', [
            'activeUsers' => $list->items,
            'pagination' => $list->pagination,
            // "Online now" heads the list, so only its first page shows it.
            'onlineUsers' => $page === 1 ? $this->userService->getOnlineViewData(new DateTimeImmutable()) : null,
        ]);
    }

    #[Route('/users/{id}/show', name: 'app_user_show')]
    #[IsGranted(PermissionEnum::USER_VIEW->value, subject: 'userEntity')]
    public function show(
        UserEntity $userEntity,
        TeamInvitationRepository $invitationRepository,
    ): Response {
        $canEdit = $this->isGranted(PermissionEnum::USER_EDIT->value, $userEntity);
        $canDelete = $this->isGranted(PermissionEnum::USER_DELETE->value, $userEntity);
        $canViewAdminComments = $this->isGranted(PermissionEnum::USER_ADMIN_COMMENTS->value);
        $user = $this->userService->getProfileViewData($userEntity, $canViewAdminComments, new DateTimeImmutable());

        // Anyone active may be invited, also a player on another team: they
        // accept only after leaving it (docs/domain/teams.md). Not one's own
        // teammates, and not oneself.
        $currentUser = $this->getUser();
        $canInvite = false;
        if ($currentUser instanceof UserEntity
            && $currentUser->team
            && $this->isGranted(PermissionEnum::TEAM_INVITE_CREATE->value, $currentUser->team)
            && $userEntity->team?->id !== $currentUser->team->id
            && $userEntity->status === UserStatusEnum::ACTIVE
            && $currentUser->id !== $userEntity->id
        ) {
            // Check if no pending invitation exists
            $canInvite = !$invitationRepository->hasPendingInvitation($currentUser->team, $userEntity);
        }

        // "Send message" opens the form with this player already chosen; not
        // on one's own profile, and not for players who can no longer log in.
        $canMessage = $currentUser instanceof UserEntity
            && $currentUser->id !== $userEntity->id
            && $userEntity->status === UserStatusEnum::ACTIVE
            && $this->isGranted(PermissionEnum::MESSAGE_CREATE->value);

        return $this->render('pages/user/show.html.twig', [
            'user' => $user,
            'canEdit' => $canEdit,
            'canDelete' => $canDelete,
            'canInvite' => $canInvite,
            'canMessage' => $canMessage,
        ]);
    }

    #[Route('/users/{id}/edit', name: 'app_user_edit')]
    #[IsGranted(PermissionEnum::USER_EDIT->value, subject: 'editedUser')]
    public function edit(
        Request $request,
        UserEntity $editedUser,
        #[CurrentUser] UserEntity $editorUser,
        AvatarManager $avatarManager,
    ): Response {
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

    #[Route('/users/{id}/invite', name: 'app_user_invite', methods: ['POST'])]
    #[IsGranted(AuthenticatedVoter::IS_AUTHENTICATED)]
    // The stateless token id that every form uses (config/packages/csrf.yaml).
    #[IsCsrfTokenValid('submit')]
    public function invite(
        UserEntity $invitedUser,
        MessageBusInterface $messageBus,
        #[CurrentUser] UserEntity $currentUser,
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
        ));

        return $this->redirectToRoute('app_user_show', ['id' => $invitedUser->id]);
    }
}
