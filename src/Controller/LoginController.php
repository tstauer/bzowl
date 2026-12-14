<?php

declare(strict_types=1);

namespace App\Controller;

use App\Integration\BZFlag\Bzbb\BzbbApiService;
use App\Security\LoginReturn;
use LogicException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class LoginController extends AbstractController
{
    #[Route('/login/bzbb', name: 'app_login')]
    public function login(Request $request, BzbbApiService $apiService): Response
    {
        LoginReturn::toPageBefore($request);

        // Redirect the user to the external BZBB login page
        return $this->redirect($apiService->getAuthorizationUrl());
    }

    #[Route('/login/bzbb-validate', name: 'app_login_check')]
    public function validateLogin(): Response
    {
        // This code is never executed because the Authenticator intercepts this route.
        // However, the route definition must exist.
        throw new LogicException('This method should not be reached.');
    }

    #[Route('/logout', name: 'app_logout')]
    public function logout(): void
    {
        // Controller can be blank: it will be intercepted by the logout key on your firewall
        throw new LogicException('This method can be blank - it will be intercepted by the logout key on your firewall');
    }
}
