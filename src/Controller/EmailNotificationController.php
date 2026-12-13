<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\UserEmailEntity;
use App\Entity\UserEntity;
use App\Enum\MessageKindEnum;
use App\Exception\EmailNotSentException;
use App\Form\Type\EmailStartType;
use App\Repository\UserEmailRepository;
use App\Security\LoginReturn;
use App\Service\EmailNotificationLinks;
use App\Service\EmailNotificationService;
use DateTimeImmutable;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authorization\Voter\AuthenticatedVoter;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * A player's own page about e-mail for private messages. Without a mail server
 * none of it exists (MailServer).
 */
#[Route('/email-notifications', condition: "service('mail_server').isConfigured()")]
final class EmailNotificationController extends AbstractController
{
    public function __construct(
        private readonly EmailNotificationService $emails,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('', name: 'app_email_notifications', methods: ['GET', 'POST'])]
    #[IsGranted(AuthenticatedVoter::IS_AUTHENTICATED)]
    public function index(Request $request, #[CurrentUser] UserEntity $user): Response
    {
        $email = $this->emails->find($user);
        if ($email !== null) {
            return $this->renderPage($email);
        }

        $form = $this->createForm(EmailStartType::class, ['kinds' => MessageKindEnum::cases()]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()
            && $this->sendLink($form, $user, $form->get('kinds')->getData())) {
            return $this->redirectToRoute('app_email_notifications');
        }

        return $this->renderPage(null, ['form' => $form]);
    }

    #[Route('/link', name: 'app_email_notifications_link', methods: ['POST'])]
    #[IsGranted(AuthenticatedVoter::IS_AUTHENTICATED)]
    // The stateless token id that every form uses (config/packages/csrf.yaml).
    #[IsCsrfTokenValid('submit')]
    public function sendLinkAgain(#[CurrentUser] UserEntity $user): Response
    {
        $email = $this->emails->find($user);
        if ($email?->pendingAddress === null) {
            return $this->redirectToRoute('app_email_notifications');
        }

        try {
            $next = $this->emails->sendLink($user, $email->pendingAddress);
        } catch (EmailNotSentException) {
            return $this->renderPage($email, ['notice' => 'not_sent'], Response::HTTP_BAD_GATEWAY);
        }

        return $next === null
            ? $this->redirectToRoute('app_email_notifications')
            : $this->renderPage($email, ['notice' => 'limit', 'next' => $next], Response::HTTP_TOO_MANY_REQUESTS);
    }

    /**
     * Opening the link changes nothing, since mail programs open links on
     * their own. Only the player can say yes, signed in: after a typing
     * mistake a stranger has the link (the user, 2026-12-13).
     */
    #[Route('/confirm/{id}', name: 'app_email_notifications_confirm', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[IsCsrfTokenValid('submit', methods: ['POST'])]
    public function confirm(
        int $id,
        Request $request,
        EmailNotificationLinks $links,
        UserEmailRepository $userEmails,
        #[CurrentUser] ?UserEntity $viewer,
    ): Response {
        $email = $links->isSigned($request) ? $userEmails->find($id) : null;
        if ($email === null || $email->pendingSince?->getTimestamp() !== $request->query->getInt('since')) {
            return $this->privately($this->render('pages/email_notifications/link_ended.html.twig', [], new Response(status: Response::HTTP_GONE)));
        }

        $isOwner = $viewer?->id === $email->user->id;
        if ($request->isMethod('POST')) {
            if (!$isOwner) {
                throw $this->createAccessDeniedException('Only the player confirms their address.');
            }
            $this->emails->confirm($email);
            $this->addFlash('email_notifications', 'on');

            return $this->redirectToRoute('app_email_notifications');
        }

        if ($viewer === null) {
            LoginReturn::remember($request);
        }

        return $this->privately($this->render('pages/email_notifications/confirm.html.twig', [
            'email' => $email,
            'isOwner' => $isOwner,
        ]));
    }

    /**
     * A link that cannot go out is a problem of the address field.
     *
     * @param list<MessageKindEnum>|null $kinds
     */
    private function sendLink(FormInterface $form, UserEntity $user, ?array $kinds = null): bool
    {
        try {
            $next = $this->emails->sendLink($user, $form->get('address')->getData(), $kinds);
        } catch (EmailNotSentException) {
            $form->get('address')->addError(new FormError($this->translator->trans('email.error.not_sent')));

            return false;
        }
        if ($next instanceof DateTimeImmutable) {
            $form->get('address')->addError(new FormError($this->translator->trans('email.error.limit')));

            return false;
        }

        return true;
    }

    /** @param array<string, mixed> $parameters */
    private function renderPage(?UserEmailEntity $email, array $parameters = [], int $status = Response::HTTP_OK): Response
    {
        $response = $this->render('pages/email_notifications/index.html.twig', ['email' => $email] + $parameters);
        if ($status !== Response::HTTP_OK) {
            $response->setStatusCode($status);
        }

        return $this->privately($response);
    }

    /** The player's own address: no cache may keep it. */
    private function privately(Response $response): Response
    {
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }
}
