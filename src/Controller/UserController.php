<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use App\Form\Type\UserEditType;
use App\Service\UserService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class UserController extends AbstractController
{
    #[Route('/users', name: 'app_user_list')]
    public function list(
        UserService $userService,
    ): Response {
        $this->denyAccessUnlessGranted(PermissionEnum::USER_VIEW->value);
        $activeUsers = $userService->getListViewData();

        return $this->render('pages/user/list.html.twig', [
            'activeUsers' => $activeUsers,
        ]);
    }

    #[Route('/users/{id}/show', name: 'app_user_show')]
    public function show(
        UserEntity $userEntity,
        UserService $userService,
    ): Response {
        $this->denyAccessUnlessGranted(PermissionEnum::USER_VIEW->value, $userEntity);
        $user = $userService->getViewData($userEntity);

        return $this->render('pages/user/show.html.twig', [
            'user' => $user,
        ]);
    }

    #[Route('/users/{id}/edit', name: 'app_user_edit')]
    public function edit(
        Request $request,
        UserEntity $editedUser,
        UserService $userService,
    ): Response {
        $this->denyAccessUnlessGranted(PermissionEnum::USER_EDIT->value, $editedUser);
        $editorUser = $this->getUser();
        if (!$editorUser instanceof UserEntity) {
            throw $this->createAccessDeniedException('You must be logged in to edit a user.');
        }

        $form = $this->createForm(UserEditType::class, $editedUser);

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $userService->updateUser($editorUser, $form->getData());

            return $this->redirectToRoute('app_user_show', ['id' => $editedUser->id]);
        }

        return $this->render('pages/user/edit.html.twig', [
            'form' => $form,
        ]);
    }
}
