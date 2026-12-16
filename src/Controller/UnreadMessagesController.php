<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use App\Service\MessageService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * The viewer's unread count for the envelope in the header, which
 * assets/controllers/inbox_count_controller.js asks for: the page itself stays
 * the same for every signed-in player. The browser's script alone decides how
 * long to remember it, so no cache may keep the answer.
 *
 * Apart from MessageController, which sends visitors to the forum's login: the
 * browser could not tell that from a lost connection. A plain 401 says that
 * the login has ended.
 */
final class UnreadMessagesController extends AbstractController
{
    #[Route('/messages/unread', name: 'app_message_unread', methods: ['GET'])]
    public function count(
        MessageService $messageService,
        #[CurrentUser] ?UserEntity $user,
    ): Response {
        if ($user === null) {
            $response = new Response(null, Response::HTTP_UNAUTHORIZED);
        } else {
            $this->denyAccessUnlessGranted(PermissionEnum::MESSAGE_VIEW->value);
            $response = $this->json($messageService->unreadInbox($user));
        }

        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }
}
