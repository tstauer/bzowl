<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\MessageEntity;
use App\Entity\UserEntity;
use App\Enum\MessageFolderEnum;
use App\Enum\PermissionEnum;
use App\Form\Type\MessageDeleteType;
use App\Form\Type\MessageEditType;
use App\Service\MessageService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authorization\Voter\AuthenticatedVoter;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted(AuthenticatedVoter::IS_AUTHENTICATED)]
final class MessageController extends AbstractController
{
    #[Route('/messages', name: 'app_message_list')]
    #[IsGranted(PermissionEnum::MESSAGE_VIEW->value)]
    public function list(
        MessageService $messageService,
        #[CurrentUser] UserEntity $user,
    ): Response {
        $messages = $messageService->getListViewData($user, MessageFolderEnum::INBOX);

        return $this->renderList($user, $messages, MessageFolderEnum::INBOX, $messageService);
    }

    private function renderList(
        UserEntity $user,
        array $messages,
        MessageFolderEnum $folder,
        MessageService $messageService,
    ): Response {
        $canCreateMessage = $this->isGranted(PermissionEnum::MESSAGE_CREATE->value, $user);

        return $this->render('pages/message/list.html.twig', [
            'canCreateMessage' => $canCreateMessage,
            'messages' => $messages,
            'currentFolder' => $folder->value,
            'unreadInboxCount' => $messageService->countUnreadInbox($user),
        ]);
    }

    /**
     * The header's envelope with the viewer's unread count, loaded by the
     * browser after the page (inbox_count_controller.js): the page itself
     * stays the same for every signed-in player. The answer is the viewer's
     * own, so no cache may keep it.
     */
    #[Route('/messages/inbox-link', name: 'app_message_inbox_link', methods: ['GET'])]
    #[IsGranted(PermissionEnum::MESSAGE_VIEW->value)]
    public function inboxLink(
        MessageService $messageService,
        #[CurrentUser] UserEntity $user,
    ): Response {
        $response = $this->render('pages/message/_inbox_link_frame.html.twig', [
            'count' => $messageService->countUnreadInbox($user),
        ]);
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }

    #[Route('/messages/{id}/show', name: 'app_message_show')]
    #[IsGranted(PermissionEnum::MESSAGE_VIEW->value, subject: 'messageEntity')]
    public function show(
        #[CurrentUser] UserEntity $user,
        MessageEntity $messageEntity,
        MessageService $messageService,
    ): Response {
        $message = $messageService->getViewDataByUser($user, $messageEntity);
        if (!$message) {
            throw $this->createNotFoundException('Message not found.');
        }

        $messageService->markAsRead($user, $messageEntity);

        return $this->render('pages/message/show.html.twig', [
            'message' => $message,
            'earlier' => $messageService->earlierMessages($user, $messageEntity),
            'canReplyToAll' => $messageService->canReplyToAll($messageEntity, $user),
            'canDelete' => $this->isGranted(PermissionEnum::MESSAGE_DELETE->value, $messageEntity),
        ]);
    }

    #[Route('/messages/{id}/delete', name: 'app_message_delete', methods: ['GET', 'POST'])]
    #[IsGranted(PermissionEnum::MESSAGE_DELETE->value, subject: 'messageEntity')]
    public function delete(
        Request $request,
        #[CurrentUser] UserEntity $user,
        MessageEntity $messageEntity,
        MessageService $messageService,
    ): Response {
        $message = $messageService->getViewDataByUser($user, $messageEntity);
        if (!$message) {
            throw $this->createNotFoundException('Message not found.');
        }

        $form = $this->createForm(MessageDeleteType::class, $messageEntity);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $messageService->deleteForUser($user, $messageEntity);

            return $this->redirectToRoute('app_message_folder', ['folder' => $message->folder->value]);
        }

        return $this->render('pages/message/delete.html.twig', [
            'form' => $form,
            'message' => $message,
        ]);
    }

    #[Route('/messages/create', name: 'app_message_create')]
    #[IsGranted(PermissionEnum::MESSAGE_CREATE->value)]
    public function create(
        Request $request,
        MessageService $messageService,
        #[CurrentUser] UserEntity $user,
    ): Response {
        $messageEntity = new MessageEntity();
        $messageService->prefillRecipients(
            $messageEntity,
            $request->query->filter('user', null, FILTER_VALIDATE_INT, ['flags' => FILTER_NULL_ON_FAILURE]),
            $request->query->filter('team', null, FILTER_VALIDATE_INT, ['flags' => FILTER_NULL_ON_FAILURE]),
            $user,
        );

        $form = $this->createForm(MessageEditType::class, $messageEntity, ['with_submission_key' => true]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $sent = $messageService->createMessage($user, $messageEntity);

            return $this->redirectToRoute('app_message_show', ['id' => $sent->id]);
        }

        // A cached copy would hand out the same key twice, and the second new
        // message would pass for a repeat of the first.
        return $this->render('pages/message/create.html.twig', [
            'form' => $form,
        ])->setPrivate();
    }

    #[Route('/messages/folder/{folder}', name: 'app_message_folder')]
    #[IsGranted(PermissionEnum::MESSAGE_VIEW->value)]
    public function folder(
        MessageService $messageService,
        MessageFolderEnum $folder,
        #[CurrentUser] UserEntity $user,
    ): Response {
        $messages = $messageService->getListViewData($user, $folder);

        return $this->renderList($user, $messages, $folder, $messageService);
    }

    #[Route('/messages/{id}/reply', name: 'app_message_reply')]
    #[Route('/messages/{id}/reply-all', name: 'app_message_reply_all', defaults: ['toAll' => true])]
    #[IsGranted(PermissionEnum::MESSAGE_VIEW->value, subject: 'originalMessage')]
    #[IsGranted(PermissionEnum::MESSAGE_CREATE->value)]
    public function reply(
        Request $request,
        MessageEntity $originalMessage,
        MessageService $messageService,
        #[CurrentUser] UserEntity $user,
        bool $toAll = false,
    ): Response {
        if ($originalMessage->sender === null) {
            throw $this->createNotFoundException('A message from the league cannot be answered.');
        }

        $copy = $messageService->getViewDataByUser($user, $originalMessage);
        if (!$copy) {
            throw $this->createNotFoundException('Message not found.');
        }

        $replyMessage = new MessageEntity();
        $replyMessage->parent = $originalMessage;
        $replyMessage->subject = str_starts_with($originalMessage->subject, 'Re: ')
            ? $originalMessage->subject
            : 'Re: ' . $originalMessage->subject;

        $messageService->addressReply($replyMessage, $originalMessage, $user, $toAll);

        $form = $this->createForm(MessageEditType::class, $replyMessage, ['with_submission_key' => true]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $sent = $messageService->createMessage($user, $replyMessage);

            return $this->redirectToRoute('app_message_show', ['id' => $sent->id]);
        }

        // Private for the same reason as the new message form.
        return $this->render('pages/message/create.html.twig', [
            'form' => $form,
            'originalMessage' => $originalMessage,
            'folder' => $copy->folder,
        ])->setPrivate();
    }
}
