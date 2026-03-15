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
use Symfony\Component\Security\Core\Authorization\Voter\AuthenticatedVoter;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted(AuthenticatedVoter::IS_AUTHENTICATED)]
final class MessageController extends AbstractController
{
    #[Route('/messages', name: 'app_message_list')]
    public function list(
        MessageService $messageService,
        #[CurrentUser] UserInterface $user,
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
        #[CurrentUser] UserEntity $user,
        MessageEntity $messageEntity,
        MessageService $messageService,
    ): Response {
        $this->denyAccessUnlessGranted(PermissionEnum::MESSAGE_VIEW->value, $messageEntity);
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
        #[CurrentUser] UserEntity $user,
    ): Response {
        $messageEntity = new MessageEntity();
        $this->denyAccessUnlessGranted(PermissionEnum::MESSAGE_CREATE->value, $messageEntity);

        $form = $this->createForm(MessageEditType::class, $messageEntity);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $messageService->createMessage($user, $messageEntity);

            return $this->redirectToRoute('app_message_show', ['id' => $messageEntity->id]);
        }

        return $this->render('pages/message/create.html.twig', [
            'form' => $form,
        ]);
    }

    #[Route('/messages/folder/{folder}', name: 'app_message_folder')]
    public function folder(
        MessageService $messageService,
        MessageFolderEnum $folder,
        #[CurrentUser] UserEntity $user,
    ): Response {
        $this->denyAccessUnlessGranted(PermissionEnum::MESSAGE_VIEW->value);

        $messages = $messageService->getListViewData($user, $folder);

        return $this->renderList($user, $messages, $folder);
    }

    #[Route('/messages/{id}/reply', name: 'app_message_reply')]
    public function reply(
        Request $request,
        MessageEntity $originalMessage,
        MessageService $messageService,
        #[CurrentUser] UserEntity $user,
    ): Response {
        $this->denyAccessUnlessGranted(PermissionEnum::MESSAGE_VIEW->value, $originalMessage);

        $replyMessage = new MessageEntity();
        $replyMessage->parent = $originalMessage;
        $replyMessage->subject = str_starts_with($originalMessage->subject, 'Re: ')
            ? $originalMessage->subject
            : 'Re: ' . $originalMessage->subject;

        foreach ($originalMessage->addressedUsers as $addressedUser) {
            $replyMessage->addressedUsers->add($addressedUser);
        }
        $replyMessage->addressedUsers->add($originalMessage->sender);

        foreach ($originalMessage->addressedTeams as $team) {
            $replyMessage->addressedTeams->add($team);
        }

        $this->denyAccessUnlessGranted(PermissionEnum::MESSAGE_CREATE->value, $replyMessage);

        $form = $this->createForm(MessageEditType::class, $replyMessage);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $messageService->createMessage($user, $replyMessage);

            return $this->redirectToRoute('app_message_show', ['id' => $replyMessage->id]);
        }

        return $this->render('pages/message/create.html.twig', [
            'form' => $form,
            'originalMessage' => $originalMessage,
        ]);
    }
}
