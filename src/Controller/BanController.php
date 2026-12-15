<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\PaginationViewData;
use App\Repository\NewsRepository;
use App\Repository\UserBanRepository;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The public list of bans from league matches, like the news: the bans of
 * this website newest first, then the announcements of the old website's
 * page "Bans" (docs/domain/users.md "Bans").
 */
final class BanController extends AbstractController
{
    public const int PAGE_SIZE = 10;

    /** The old website's page "Bans": its announcements kept this path. */
    public const string OLD_PAGE = 'Bans/';

    /** How long a ban stays in the list after it ended. */
    private const string KEPT_FOR = '-12 months';

    #[Route('/bans', name: 'app_ban_list', methods: ['GET'])]
    public function index(
        UserBanRepository $banRepository,
        NewsRepository $newsRepository,
        ClockInterface $clock,
        #[MapQueryParameter] int $page = 1,
    ): Response {
        // Two kinds in one list without a UNION: a page takes the bans it
        // reaches first, then fills up with the old announcements.
        $bans = new Paginator($banRepository->createListQueryBuilder($clock->now()->modify(self::KEPT_FOR)), false);
        $announcements = new Paginator($newsRepository->createLatestListQueryBuilder(self::OLD_PAGE), false);
        $banCount = count($bans);

        $pagination = new PaginationViewData($page, self::PAGE_SIZE, $banCount + count($announcements));
        if ($pagination->isOutOfRange()) {
            throw $this->createNotFoundException(sprintf('Bans list page %d does not exist.', $page));
        }

        $offset = $pagination->offset();
        $banItems = [];
        if ($offset < $banCount) {
            $bans->getQuery()->setFirstResult($offset)->setMaxResults(self::PAGE_SIZE);
            $banItems = iterator_to_array($bans, false);
        }
        $announcementItems = [];
        $left = self::PAGE_SIZE - count($banItems);
        if ($left > 0) {
            $announcements->getQuery()->setFirstResult(max(0, $offset - $banCount))->setMaxResults($left);
            $announcementItems = iterator_to_array($announcements, false);
        }

        $response = $this->render('pages/ban/list.html.twig', [
            'bans' => $banItems,
            'announcements' => $announcementItems,
            'pagination' => $pagination,
            'now' => $clock->now(),
        ]);
        // Names and reasons of players: readable, but not for search engines.
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }

    /** The old website's address of the page. */
    #[Route('/Bans/', name: 'app_ban_list_old', methods: ['GET'])]
    public function oldAddress(): Response
    {
        return $this->redirectToRoute('app_ban_list', status: Response::HTTP_MOVED_PERMANENTLY);
    }
}
