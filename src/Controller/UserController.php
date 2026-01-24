<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use App\Service\UserService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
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
}
