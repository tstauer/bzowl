<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use App\Exception\StaticPageChangedException;
use App\Form\Type\StaticPageEditType;
use App\Form\Type\StaticPageNameType;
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

    #[Route('/pages/add', name: 'app_static_page_add', methods: ['GET', 'POST'])]
    public function add(Request $request): Response
    {
        $form = $this->createForm(StaticPageNameType::class);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            ['title' => $title, 'address' => $address] = $form->getData();
            $this->staticPagesService->add('/' . $address . '/', $title);

            return $this->redirectToRoute('app_static_page_edit', ['address' => $address . '/']);
        }

        return $this->render('pages/static_name.html.twig', ['form' => $form, 'page' => null]);
    }

    #[Route('/pages/rename/{address}', name: 'app_static_page_rename', requirements: ['address' => '.+'], methods: ['GET', 'POST'])]
    public function rename(Request $request, string $address): Response
    {
        $page = $this->staticPagesService->find($address);
        if ($page === null || $page->isHome()) {
            throw $this->createNotFoundException(sprintf('There is no page "%s" to rename.', $address));
        }

        $form = $this->createForm(StaticPageNameType::class, null, ['page' => $page]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            $this->staticPagesService->rename($page->address, isset($data['address']) ? '/' . $data['address'] . '/' : $page->address, $data['title']);

            return $this->redirectToRoute('app_static_page_list');
        }

        return $this->render('pages/static_name.html.twig', ['form' => $form, 'page' => $page]);
    }

    #[Route('/pages/delete/{address}', name: 'app_static_page_delete', requirements: ['address' => '.+'], methods: ['GET', 'POST'])]
    public function delete(Request $request, string $address): Response
    {
        $page = $this->staticPagesService->find($address);
        if ($page === null || $page->isHome() || $page->isFixed()) {
            throw $this->createNotFoundException(sprintf('There is no page "%s" to delete.', $address));
        }

        $form = $this->createFormBuilder()->getForm();
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->staticPagesService->delete($page->address);

            return $this->redirectToRoute('app_static_page_list');
        }

        return $this->render('pages/static_delete.html.twig', [
            'form' => $form,
            'page' => $page,
            // The edit page takes no empty text in place of an old one.
            'canBeEmptied' => $page->content !== '' && !$this->staticPagesService->findForEdit($page->address)->isOldText,
        ]);
    }

    /** /pages/edit/Rules/ for the page /Rules/, /pages/edit for the home text; ?version=3 to bring that version back. */
    #[Route('/pages/edit/{address}', name: 'app_static_page_edit', requirements: ['address' => '.*'], defaults: ['address' => ''], methods: ['GET', 'POST'])]
    public function edit(
        Request $request,
        string $address,
        StaticPageRenderer $renderer,
        #[CurrentUser] UserEntity $user,
        #[MapQueryParameter] ?int $version = null,
    ): Response {
        $page = $this->staticPagesService->find($address)
            ?? throw $this->createNotFoundException(sprintf('There is no page "%s" to edit.', $address));
        $text = $this->staticPagesService->findForEdit($page->address);
        $older = $version === null ? null : $this->staticPagesService->findVersion($page->address, $version)
            ?? throw $this->createNotFoundException(sprintf('"%s" has no version %d.', $page->address, $version));
        // A text of the old website has no Markdown to put into the field, so it is only read.
        $isOlderOldText = $older?->isOldText() ?? false;

        $form = $this->createForm(
            StaticPageEditType::class,
            ['rawContent' => $older !== null && !$isOlderOldText ? $older->markdown : $text->markdown, 'openedNumber' => $text->number],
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

        if ($conflict !== null) {
            // It is about the text as it is now, whatever the admin started from.
            $older = null;
        }
        $readable = static fn(string $html): string => StaticPageRenderer::openLinksInNewTab($renderer->clean($html));

        return $this->render('pages/static_edit.html.twig', [
            'page' => $page,
            'form' => $form,
            'conflict' => $conflict,
            'text' => $text,
            'oldText' => $text->isOldText && $conflict === null ? $readable($text->content) : null,
            'older' => $older,
            'olderOldText' => $older !== null && $isOlderOldText ? $readable($older->content) : null,
            'differences' => $older === null ? [] : [
                'static_page.label.only_older' => StaticPagesService::linesOnlyIn($older->markdown, $text->markdown),
                'static_page.label.only_current' => StaticPagesService::linesOnlyIn($text->markdown, $older->markdown),
            ],
            'olderVersions' => $older === null && $conflict === null ? $this->staticPagesService->olderVersions($page->address, $text) : [],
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
