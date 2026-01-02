<?php

namespace App\Controller;

use App\Entity\PathEntity;
use App\Repository\PathRepository;
use App\Service\StaticPagesService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

class DynamicPageController extends AbstractController
{
    public function __construct(
        private readonly PathRepository $cmsPathRepository,
        private readonly StaticPagesService $staticPagesService,
    ) {}

    #[Route('/', name: 'app_home')]
    public function index(): Response
    {
        $path = $this->cmsPathRepository->findByRequestPath('/');

        if ($path) {
            return $this->handleLegacyAddon($path);
        }

        return $this->render('pages/home.html.twig', [
            'title' => 'Home',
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
            throw new NotFoundHttpException('Page not found');
        }

        // Map old add-ons to modern controllers/templates
        return $this->handleLegacyAddon($cmsPath);
    }

    private function handleLegacyAddon(PathEntity $cmsPath): Response
    {
        $addon = $cmsPath->getAddon();
        $title = $cmsPath->getTitle();

        return match($addon) {
            'staticPageEditor' => $this->render('pages/static.html.twig', [
                'title' => $title,
                'path' => $cmsPath->getRequestPath(),
                'content' => $this->staticPagesService->getContent($cmsPath->getRequestPath()),
            ]),
            'newsSystem' => $this->forward('App\Controller\NewsController::index'),
            'teamSystem' => $this->forward('App\Controller\TeamsController::index'),
            'pmSystem' => $this->render('pm/index.html.twig', ['title' => $title]),
            'onlineUserSystem' => $this->render('users/online.html.twig', ['title' => $title]),
            'logoutSystem' => $this->redirectToRoute('app_logout'),
            default => $this->render('pages/generic.html.twig', [
                'title' => $title,
                'addon' => $addon,
                'message' => 'Legacy add-on not yet migrated: ' . $addon
            ])
        };
    }
}
