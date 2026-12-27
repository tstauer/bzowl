<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\ServerEntity;
use App\Enum\PermissionEnum;
use App\Form\Type\ServerDeleteType;
use App\Form\Type\ServerEditType;
use App\Repository\MatchRepository;
use App\Repository\ServerRepository;
use App\Service\ServerApiTokenService;
use App\Service\ServerListService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class ServerController extends AbstractController
{
    #[Route('/servers', name: 'app_server_list', methods: ['GET'])]
    #[IsGranted(PermissionEnum::SERVER_VIEW->value)]
    public function list(ServerListService $serverListService): Response
    {
        $canAdd = $this->isGranted(PermissionEnum::SERVER_ADD->value);
        $canEdit = $this->isGranted(PermissionEnum::SERVER_EDIT->value);
        $canDelete = $this->isGranted(PermissionEnum::SERVER_DELETE->value);
        $stats = $serverListService->getStats();

        return $this->render('pages/server/list.html.twig', [
            'stats' => $stats,
            'canAdd' => $canAdd,
            'canEdit' => $canEdit,
            'canDelete' => $canDelete,
        ]);
    }

    #[Route('/servers/add', name: 'app_server_list_add', methods: ['GET', 'POST'])]
    #[IsGranted(PermissionEnum::SERVER_ADD->value)]
    public function add(
        EntityManagerInterface $entityManager,
        Request $request
    ): Response {
        $server = new ServerEntity();
        $form = $this->createForm(ServerEditType::class, $server);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($server);
            $entityManager->flush();

            return $this->redirectToRoute('app_server_list');
        }

        return $this->render('pages/server/add.html.twig', [
            'form' => $form,
        ]);
    }

    #[Route('/servers/{id}/edit', name: 'app_server_list_edit', methods: ['GET', 'POST'])]
    #[IsGranted(PermissionEnum::SERVER_EDIT->value)]
    public function edit(
        EntityManagerInterface $entityManager,
        Request $request,
        ServerRepository $serverRepository,
        int $id
    ): Response {
        $server = $serverRepository->find($id);
        if (!$server) {
            throw $this->createNotFoundException('Server not found.');
        }

        $form = $this->createForm(ServerEditType::class, $server);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $server->lastPlayerUpdate = null;
            $entityManager->flush();

            return $this->redirectToRoute('app_server_list');
        }

        return $this->render('pages/server/edit.html.twig', [
            'form' => $form,
        ]);
    }

    #[Route('/servers/{id}/delete', name: 'app_server_list_delete', methods: ['GET', 'POST'])]
    #[IsGranted(PermissionEnum::SERVER_DELETE->value)]
    public function delete(
        EntityManagerInterface $entityManager,
        Request $request,
        ServerRepository $serverRepository,
        ServerApiTokenService $serverApiTokenService,
        MatchRepository $matchRepository,
        int $id
    ): Response {
        $server = $serverRepository->find($id);
        if (!$server) {
            throw $this->createNotFoundException('Server not found.');
        }

        $form = $this->createForm(ServerDeleteType::class, $server);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->remove($server);
            $entityManager->flush();

            return $this->redirectToRoute('app_server_list');
        }

        return $this->render('pages/server/delete.html.twig', [
            'form' => $form,
            'server' => $server->toArray(),
            'reportsMatches' => $serverApiTokenService->hasToken($server),
            'hasMatches' => $matchRepository->count(['server' => $server]) > 0,
        ]);
    }
}
