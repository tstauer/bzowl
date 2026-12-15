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
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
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
        // The old website's ban announcements are in the list of bans only.
        if (!$news || $news->page === BanController::OLD_PAGE) {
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
        NewsRepository $newsRepository,
        Request $request,
        #[CurrentUser] UserEntity $user,
    ): Response {
        $news = new NewsEntity();
        // Always the logged-in user: the one-time key is unique per author.
        $news->author = $user;

        $form = $this->createForm(NewsEditType::class, $news, [
            'allow_author_override' => $this->isGranted(PermissionEnum::NEWS_SET_AUTHOR->value),
            'with_submission_key' => true,
        ]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            // The same form sent again adds nothing: the entry is on the list already.
            if (!$this->isAddedAlready($newsRepository, $news)) {
                $entityManager->persist($news);
                try {
                    $entityManager->flush();
                } catch (UniqueConstraintViolationException $exception) {
                    // Sent twice at the same moment: the database let the other request store it.
                    // The entity manager is closed now, so only read.
                    if (!$this->isAddedAlready($newsRepository, $news)) {
                        throw $exception;
                    }
                }
            }

            return $this->redirectToRoute('app_news_list');
        }

        // A cached copy would hand out the same key twice, and the second new
        // entry would pass for a repeat of the first.
        return $this->render('pages/news/add.html.twig', [
            'form' => $form,
        ])->setPrivate();
    }

    /**
     * Without a key there is no repeat: looking for "no key" would find any
     * older entry of that author.
     */
    private function isAddedAlready(NewsRepository $newsRepository, NewsEntity $news): bool
    {
        if ($news->submissionKey === null) {
            return false;
        }

        return $newsRepository->findOneBy(['author' => $news->author, 'submissionKey' => $news->submissionKey]) !== null;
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

        // As stored: the form writes what was typed into the entry, even when it is refused.
        $title = $news->title;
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
            'entryId' => $news->id,
            'entryTitle' => $title,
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
