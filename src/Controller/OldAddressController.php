<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Bookmarks and forum links to an old website lead to the pages here. An
 * import keeps the numbers of players, teams, and matches
 * (docs/operations/import.md), so a link to one of them leads to it.
 * Whatever else follows the "?" is dropped. /Bans/ has its own redirect
 * (BanController).
 */
final class OldAddressController extends AbstractController
{
    #[Route('/Players/', name: 'app_player_list_old', defaults: ['list' => 'app_user_list', 'page' => 'app_user_show'], methods: ['GET'])]
    #[Route('/Teams/', name: 'app_team_list_old', defaults: ['list' => 'app_team_list', 'page' => 'app_team_show'], methods: ['GET'])]
    #[Route('/Matches/', name: 'app_match_list_old', defaults: ['list' => 'app_match_list'], methods: ['GET'])]
    #[Route('/News/', name: 'app_news_list_old', defaults: ['list' => 'app_news_list'], methods: ['GET'])]
    #[Route('/PM/', name: 'app_message_list_old', defaults: ['list' => 'app_message_list'], methods: ['GET'])]
    #[Route('/Pages/', name: 'app_static_page_list_old', defaults: ['list' => 'app_static_page_list'], methods: ['GET'])]
    #[Route('/Online/', name: 'app_user_list_old', defaults: ['list' => 'app_user_list'], methods: ['GET'])]
    #[Route('/players', name: 'app_player_list_other', defaults: ['list' => 'app_user_list'], methods: ['GET'])]
    public function list(Request $request, string $list, ?string $page = null): Response
    {
        $number = $request->query->all()['profile'] ?? null;
        if ($page !== null && is_string($number) && ctype_digit($number)) {
            return $this->redirectToRoute($page, ['id' => $number], Response::HTTP_MOVED_PERMANENTLY);
        }

        return $this->redirectToRoute($list, status: Response::HTTP_MOVED_PERMANENTLY);
    }

    /** What follows the number was a name or a part of the page. After every page that is here today. */
    #[Route('/players/{id}/{rest}', name: 'app_player_old', requirements: ['id' => '\d+'], defaults: ['page' => 'app_user_show', 'rest' => ''], methods: ['GET'], priority: -1)]
    #[Route('/teams/{id}/{rest}', name: 'app_team_old', requirements: ['id' => '\d+'], defaults: ['page' => 'app_team_show', 'rest' => ''], methods: ['GET'], priority: -1)]
    #[Route('/matches/{id}', name: 'app_match_old', requirements: ['id' => '\d+'], defaults: ['page' => 'app_match_show'], methods: ['GET'], priority: -1)]
    public function show(string $id, string $page): Response
    {
        return $this->redirectToRoute($page, ['id' => $id], Response::HTTP_MOVED_PERMANENTLY);
    }
}
