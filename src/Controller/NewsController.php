<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\NewsEntity;
use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use App\Form\Type\NewsDeleteType;
use App\Form\Type\NewsEditType;
use App\Repository\NewsRepository;
use App\Service\ListPaginator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class NewsController extends AbstractController
{
    private const string DEFAULT_PAGE = 'news';

    /** Entries per page on the news list — each entry is shown in full. */
    public const int LIST_PAGE_SIZE = 10;

    #[Route('/news', name: 'app_news_list', methods: ['GET'])]
    public function index(
        NewsRepository $newsRepository,
        ListPaginator $listPaginator,
        #[MapQueryParameter] int $page = 1,
    ): Response {
        $list = $listPaginator->paginate(
            $newsRepository->createLatestListQueryBuilder(self::DEFAULT_PAGE),
            $page,
            self::LIST_PAGE_SIZE,
        );
        if ($list === null) {
            throw $this->createNotFoundException(sprintf('News list page %d does not exist.', $page));
        }

        return $this->render('pages/news/list.html.twig', [
            'entries' => $list->items,
            'pagination' => $list->pagination,
            'canAdd' => $this->isGranted(PermissionEnum::NEWS_ADD->value),
        ]);
    }

    #[Route('/news/{id}', name: 'app_news_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(NewsRepository $newsRepository, int $id): Response
    {
        $news = $newsRepository->find($id);
        if (!$news) {
            throw $this->createNotFoundException('News entry not found.');
        }

        return $this->render('pages/news/show.html.twig', [
            'entry' => $news,
            'canEdit' => $this->isGranted(PermissionEnum::NEWS_EDIT->value),
            'canDelete' => $this->isGranted(PermissionEnum::NEWS_DELETE->value),
        ]);
    }

    #[Route('/news/add', name: 'app_news_add', methods: ['GET', 'POST'])]
    #[IsGranted(PermissionEnum::NEWS_ADD->value)]
    public function add(
        EntityManagerInterface $entityManager,
        Request $request
    ): Response {
        $news = new NewsEntity();
        $user = $this->getUser();
        if ($user instanceof UserEntity) {
            $news->author = $user;
        }

        $form = $this->createForm(NewsEditType::class, $news, [
            'allow_author_override' => $this->isGranted(PermissionEnum::NEWS_SET_AUTHOR->value),
        ]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($news);
            $entityManager->flush();

            return $this->redirectToRoute('app_news_list');
        }

        return $this->render('pages/news/add.html.twig', [
            'form' => $form,
        ]);
    }

    #[Route('/news/{id}/edit', name: 'app_news_edit', methods: ['GET', 'POST'])]
    #[IsGranted(PermissionEnum::NEWS_EDIT->value)]
    public function edit(
        EntityManagerInterface $entityManager,
        Request $request,
        NewsRepository $newsRepository,
        int $id
    ): Response {
        $news = $newsRepository->find($id);
        if (!$news) {
            throw $this->createNotFoundException('News entry not found.');
        }

        $form = $this->createForm(NewsEditType::class, $news, [
            'allow_author_override' => $this->isGranted(PermissionEnum::NEWS_SET_AUTHOR->value),
        ]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            return $this->redirectToRoute('app_news_list');
        }

        return $this->render('pages/news/edit.html.twig', [
            'form' => $form,
        ]);
    }

    #[Route('/news/{id}/delete', name: 'app_news_delete', methods: ['GET', 'POST'])]
    #[IsGranted(PermissionEnum::NEWS_DELETE->value)]
    public function delete(
        EntityManagerInterface $entityManager,
        Request $request,
        NewsRepository $newsRepository,
        int $id
    ): Response {
        $news = $newsRepository->find($id);
        if (!$news) {
            throw $this->createNotFoundException('News entry not found.');
        }

        $form = $this->createForm(NewsDeleteType::class, $news);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->remove($news);
            $entityManager->flush();

            return $this->redirectToRoute('app_news_list');
        }

        return $this->render('pages/news/delete.html.twig', [
            'form' => $form,
            'entry' => $news,
        ]);
    }
}
