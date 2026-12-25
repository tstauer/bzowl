<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use App\Exception\StaticPageChangedException;
use App\Form\Type\StaticPageEditType;
use App\Service\DroppedPictureFinder;
use App\Service\StaticPageRenderer;
use App\Service\StaticPagesService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Admins write the league's own texts: the home text, "Rules", "FAQ", and the like (docs/domain/static-pages.md). */
#[IsGranted(PermissionEnum::EDIT_STATIC_PAGES->value)]
final class StaticPageController extends AbstractController
{
    public function __construct(private readonly StaticPagesService $staticPagesService)
    {
    }

    #[Route('/pages', name: 'app_static_page_list', methods: ['GET'])]
    public function list(): Response
    {
        return $this->render('pages/static_list.html.twig', ['pages' => $this->staticPagesService->list()]);
    }

    /** /pages/edit/Rules/ for the page /Rules/, /pages/edit for the home text. */
    #[Route('/pages/edit/{address}', name: 'app_static_page_edit', requirements: ['address' => '.*'], defaults: ['address' => ''], methods: ['GET', 'POST'])]
    public function edit(Request $request, string $address, StaticPageRenderer $renderer, #[CurrentUser] UserEntity $user): Response
    {
        $page = $this->staticPagesService->find($address)
            ?? throw $this->createNotFoundException(sprintf('There is no page "%s" to edit.', $address));
        $text = $this->staticPagesService->findForEdit($page->address);

        $form = $this->createForm(
            StaticPageEditType::class,
            ['rawContent' => $text->markdown, 'openedNumber' => $text->number],
            ['is_home' => $page->isHome(), 'is_old_text' => $text->isOldText],
        );
        $form->handleRequest($request);
        $conflict = null;
        if ($form->isSubmitted() && $form->isValid()) {
            ['rawContent' => $markdown, 'openedNumber' => $openedNumber] = $form->getData();
            try {
                $this->staticPagesService->save($page->address, $markdown, $user, (int) $openedNumber);

                return $page->isHome()
                    ? $this->redirectToRoute('app_home')
                    // Without its slash in front: "//Rules/" would be another website.
                    : $this->redirectToRoute('app_dynamic_page', ['path' => ltrim($page->address, '/')]);
            } catch (StaticPageChangedException) {
                $conflict = $this->staticPagesService->conflict($page->address, (int) $openedNumber);
                // A form of its own: the submitted one keeps showing the old
                // number. The next press replaces the other text on purpose.
                $form = $this->createForm(
                    StaticPageEditType::class,
                    ['rawContent' => $markdown, 'openedNumber' => $conflict->number],
                    ['is_home' => $page->isHome()],
                );
            }
        }

        return $this->render('pages/static_edit.html.twig', [
            'page' => $page,
            'form' => $form,
            'conflict' => $conflict,
            'oldText' => $text->isOldText && $conflict === null ? StaticPageRenderer::openLinksInNewTab($renderer->clean($text->content)) : null,
        ], new Response(status: $conflict === null ? Response::HTTP_OK : Response::HTTP_CONFLICT))->setPrivate();
    }

    /**
     * The text rendered as saving renders it, asked by
     * description_preview_controller.js after a pause in typing. Nothing is saved.
     */
    #[Route('/pages/preview', name: 'app_static_page_preview', methods: ['POST'])]
    public function preview(
        Request $request,
        StaticPageRenderer $renderer,
        DroppedPictureFinder $pictureFinder,
        #[MapQueryParameter] bool $home = false,
    ): Response {
        $text = $request->request->getString('text');

        return $this->render('pages/_static_preview.html.twig', [
            'html' => StaticPageRenderer::openLinksInNewTab($renderer->render($text)),
            'droppedPictures' => $pictureFinder->find($text),
            'isHome' => $home,
        ])->setPrivate();
    }
}
