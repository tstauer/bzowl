<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\StaticPageViewData;
use App\Entity\PathEntity;
use App\Enum\PermissionEnum;
use App\Repository\PathRepository;
use App\Service\HomePageService;
use App\Service\StaticPagesService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Logout\LogoutUrlGenerator;

class DynamicPageController extends AbstractController
{
    public function __construct(
        private readonly PathRepository $cmsPathRepository,
        private readonly StaticPagesService $staticPagesService,
        private readonly HomePageService $homePageService,
        #[Autowire(service: 'security.logout_url_generator')]
        private readonly LogoutUrlGenerator $logoutUrlGenerator,
    ) {}

    #[Route('/', name: 'app_home')]
    public function index(): Response
    {
        $path = $this->cmsPathRepository->findByRequestPath('/');

        if ($path) {
            return $this->handleLegacyAddon($path);
        }

        $news = $this->homePageService->getNews();

        return $this->render('pages/home.html.twig', [
            'title' => 'Home',
            'introText' => $this->staticPagesService->getContent(StaticPagesService::HOME),
            'canEditText' => $this->isGranted(PermissionEnum::EDIT_STATIC_PAGES->value),
            'news' => $news['items'],
            'newsTotal' => $news['total'],
            // Same rule as the match list: no results for viewers who may not see matches.
            'latestResults' => $this->isGranted(PermissionEnum::MATCH_VIEW->value)
                ? $this->homePageService->getLatestResults()
                : [],
        ]);
    }

    #[Route('/{path}', name: 'app_dynamic_page', priority: -1, requirements: ['path' => '.+'])]
    public function dynamicPage(string $path): Response
    {
        // Add trailing slash if not present for consistency with old system
        $requestPath = '/' . ltrim($path, '/');
        if (!str_ends_with($requestPath, '/')) {
            $requestPath .= '/';
        }

        $cmsPath = $this->cmsPathRepository->findByRequestPath($requestPath);

        if (!$cmsPath) {
            // "Rules" and "FAQ" are there before anyone wrote them.
            $page = $this->staticPagesService->find($requestPath)
                ?? throw new NotFoundHttpException('Page not found');

            return $this->renderStaticPage($page);
        }

        // Map old add-ons to modern controllers/templates
        return $this->handleLegacyAddon($cmsPath);
    }

    private function renderStaticPage(StaticPageViewData $page): Response
    {
        return $this->render('pages/static.html.twig', [
            'page' => $page,
            'canEdit' => $this->isGranted(PermissionEnum::EDIT_STATIC_PAGES->value),
        ]);
    }

    private function handleLegacyAddon(PathEntity $cmsPath): Response
    {
        $addon = $cmsPath->getAddon();
        $title = $cmsPath->getTitle();

        return match($addon) {
            'staticPageEditor' => $this->renderStaticPage(new StaticPageViewData(
                $cmsPath->getRequestPath(),
                $title,
                $this->staticPagesService->getContent($cmsPath->getRequestPath()),
            )),
            'newsSystem' => $this->forward('App\Controller\NewsController::index'),
            'pmSystem' => $this->render('pm/index.html.twig', ['title' => $title]),
            // "Online now" heads the player list now (presence heartbeat).
            'onlineUserSystem' => $this->redirectToRoute('app_user_list'),
            'logoutSystem' => $this->redirect($this->logoutUrlGenerator->getLogoutPath()),
            default => $this->render('pages/generic.html.twig', [
                'title' => $title,
                'addon' => $addon,
                'message' => 'Legacy add-on not yet migrated: ' . $addon
            ])
        };
    }
}
