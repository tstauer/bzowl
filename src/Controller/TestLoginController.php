<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Route holder for the test-only E2E login (see TestLoginAuthenticator).
 *
 * The route lives in config/routes/test_login.yaml and is only imported in
 * dev and test. When the authenticator is enabled it intercepts every request
 * on that route, so this action only runs while the fence is closed — it then
 * answers with the same 404 a production router would produce, so callers
 * cannot tell "disabled" from "does not exist".
 */
final class TestLoginController extends AbstractController
{
    public function testLogin(): Response
    {
        throw new NotFoundHttpException('Test login is not available.');
    }
}
