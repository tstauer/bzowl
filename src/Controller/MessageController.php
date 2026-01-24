<?php

namespace App\Controller;

use App\Entity\MessageEntity;
use App\Entity\UserEntity;
use App\Enum\MessageFolderEnum;
use App\Enum\PermissionEnum;
use App\Form\Type\MessageEditType;
use App\Service\MessageService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\User\UserInterface;

final class MessageController extends AbstractController
{
    #[Route('/messages', name: 'app_message_list')]
    public function list(
        MessageService $messageService,
        UserInterface $user,
    ): Response {
        $this->denyAccessUnlessGranted(PermissionEnum::MESSAGE_VIEW->value);
        $messages = $messageService->getList();

        return $this->renderList($user, $messages, MessageFolderEnum::INBOX);
    }

    private function renderList(UserInterface $user, array $messages, MessageFolderEnum $folder): Response
    {
        $canCreateMessage = $this->isGranted(PermissionEnum::MESSAGE_CREATE->value, $user);

        return $this->render('pages/message/list.html.twig', [
            'canCreateMessage' => $canCreateMessage,
            'messages' => $messages,
            'currentFolder' => $folder->value,
            'unreadInboxCount' => 0,
        ]);
    }

    #[Route('/messages/{id}/show', name: 'app_message_show')]
    public function show(
        UserInterface $user,
        MessageEntity $messageEntity,
        MessageService $messageService,
    ): Response {
        $this->denyAccessUnlessGranted(PermissionEnum::MESSAGE_VIEW->value, $messageEntity);
        if (!$user instanceof UserEntity) {
            throw $this->createAccessDeniedException('You must be logged in to view a message.');
        }
        $message = $messageService->getViewDataByUser($user, $messageEntity);
        if (!$message) {
            throw $this->createNotFoundException('Message not found.');
        }

        return $this->render('pages/message/show.html.twig', [
            'message' => $message,
        ]);
    }


    #[Route('/messages/create', name: 'app_message_create')]
    public function create(
        Request $request,
        MessageService $messageService,
    ): Response {
        $messageEntity = new MessageEntity();
        $this->denyAccessUnlessGranted(PermissionEnum::MESSAGE_CREATE->value, $messageEntity);
        $user = $this->getUser();
        if (!$user instanceof UserEntity) {
            throw $this->createAccessDeniedException('You must be logged in to create a message.');
        }

        $form = $this->createForm(MessageEditType::class, $messageEntity);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $messageService->createMessage($user, $messageEntity);

            return $this->redirectToRoute('app_message_show', ['id' => $messageEntity->id]);
        }

        return $this->render('pages/team/create.html.twig', [
            'form' => $form,
        ]);
    }

    #[Route('/messages/folder/{folder}', name: 'app_message_folder')]
    public function folder(
        MessageService $messageService,
        MessageFolderEnum $folder,
        UserInterface $user,
    ): Response {
        $this->denyAccessUnlessGranted(PermissionEnum::MESSAGE_VIEW->value);
        if (!$user instanceof UserEntity) {
            throw $this->createAccessDeniedException('You must be logged in to view messages.');
        }

        $messages = $messageService->getListViewData($user, $folder);

        return $this->renderList($user, $messages, $folder);
    }

}
