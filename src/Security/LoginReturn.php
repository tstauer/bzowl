<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\HttpFoundation\Request;

/**
 * Where a login leads: back to where the player wanted to be (the user,
 * 2026-12-14). Only pages of this website count, so no link from outside can
 * choose it. Kept as full addresses: the path "//example.org" alone would be
 * another website.
 */
final class LoginReturn
{
    private const string KEY = 'login_return';

    /** A page that cannot be shown without a login. */
    public static function toRefusedPage(Request $page): void
    {
        // A tab left open keeps loading its frames after the session ended.
        if ($page->isMethodSafe() && !$page->headers->has('Turbo-Frame')) {
            $page->getSession()->set(self::KEY, $page->getUri());
        }
    }

    /** The page whose "Log in" was pressed. */
    public static function toPageBefore(Request $login): void
    {
        $before = (string) $login->headers->get('Referer');
        if (str_starts_with($before, $login->getSchemeAndHttpHost() . '/')) {
            $login->getSession()->set(self::KEY, $before);
        }
    }

    /** Once; null: the home page. */
    public static function take(Request $login): ?string
    {
        return $login->hasSession() ? $login->getSession()->remove(self::KEY) : null;
    }
}
