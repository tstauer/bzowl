<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use App\Form\Type\UserDeleteType;
use App\Form\Type\UserEditType;
use App\Service\UserService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class UserController extends AbstractController
{
    public function __construct(
        private readonly UserService $userService,
    ) {}

    #[Route('/users', name: 'app_user_list')]
    public function list(
    ): Response {
        $this->denyAccessUnlessGranted(PermissionEnum::USER_VIEW->value);
        $activeUsers = $this->userService->getListViewData();

        return $this->render('pages/user/list.html.twig', [
            'activeUsers' => $activeUsers,
        ]);
    }

    #[Route('/users/{id}/show', name: 'app_user_show')]
    public function show(
        UserEntity $userEntity,
    ): Response {
        $this->denyAccessUnlessGranted(PermissionEnum::USER_VIEW->value, $userEntity);
        $canEdit = $this->isGranted(PermissionEnum::USER_EDIT->value, $userEntity);
        $canDelete = $this->isGranted(PermissionEnum::USER_DELETE->value, $userEntity);
        $canViewAdminComments = $this->isGranted(PermissionEnum::USER_ADMIN_COMMENTS->value);
        $user = $this->userService->getViewData($userEntity, $canViewAdminComments);

        return $this->render('pages/user/show.html.twig', [
            'user' => $user,
            'canEdit' => $canEdit,
            'canDelete' => $canDelete,
        ]);
    }

    #[Route('/users/{id}/edit', name: 'app_user_edit')]
    public function edit(
        Request $request,
        UserEntity $editedUser,
    ): Response {
        $this->denyAccessUnlessGranted(PermissionEnum::USER_EDIT->value, $editedUser);
        $editorUser = $this->getUser();
        if (!$editorUser instanceof UserEntity) {
            throw $this->createAccessDeniedException('You must be logged in to edit a user.');
        }

        $form = $this->createForm(UserEditType::class, $editedUser);

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->userService->updateUser($editorUser, $form->getData());

            return $this->redirectToRoute('app_user_show', ['id' => $editedUser->id]);
        }

        return $this->render('pages/user/edit.html.twig', [
            'form' => $form,
        ]);
    }

    #[Route('/users/{id}/delete', name: 'app_user_delete')]
    public function delete(
        Request $request,
        UserEntity $userEntity,
    ): Response {
        $this->denyAccessUnlessGranted(PermissionEnum::USER_DELETE->value, $userEntity);
        $editorUser = $this->getUser();
        if (!$editorUser instanceof UserEntity) {
            throw $this->createAccessDeniedException('You must be logged in to delete a user.');
        }

        $form = $this->createForm(UserDeleteType::class, $userEntity);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->userService->deleteUser($editorUser, $userEntity);

            return $this->redirectToRoute('app_user_list');
        }

        return $this->render('pages/user/delete.html.twig', [
            'form' => $form,
        ]);
    }
}
