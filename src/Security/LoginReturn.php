<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\HttpFoundation\Request;

/**
 * A page that sends a visitor to the login and wants them back after it. Every
 * other login ends on the home page. Only a page of this website remembers
 * itself here, so no link from outside can choose where a login leads.
 */
final class LoginReturn
{
    private const string KEY = 'login_return';

    public static function remember(Request $page): void
    {
        $page->getSession()->set(self::KEY, $page->getRequestUri());
    }

    /** Once: the next login ends on the home page again. */
    public static function take(Request $login): ?string
    {
        return $login->hasSession() ? $login->getSession()->remove(self::KEY) : null;
    }
}
