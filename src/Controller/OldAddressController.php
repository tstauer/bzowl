<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Bookmarks and forum links to the old website's lists lead to the lists
 * here. What follows the "?" is dropped: the old ids mean nothing here.
 * /Bans/ has its own redirect (BanController).
 */
final class OldAddressController extends AbstractController
{
    #[Route('/Teams/', name: 'app_team_list_old', defaults: ['route' => 'app_team_list'], methods: ['GET'])]
    #[Route('/Matches/', name: 'app_match_list_old', defaults: ['route' => 'app_match_list'], methods: ['GET'])]
    #[Route('/News/', name: 'app_news_list_old', defaults: ['route' => 'app_news_list'], methods: ['GET'])]
    #[Route('/PM/', name: 'app_message_list_old', defaults: ['route' => 'app_message_list'], methods: ['GET'])]
    #[Route('/Pages/', name: 'app_static_page_list_old', defaults: ['route' => 'app_static_page_list'], methods: ['GET'])]
    #[Route('/Online/', name: 'app_user_list_old', defaults: ['route' => 'app_user_list'], methods: ['GET'])]
    public function __invoke(string $route): Response
    {
        return $this->redirectToRoute($route, status: Response::HTTP_MOVED_PERMANENTLY);
    }
}
