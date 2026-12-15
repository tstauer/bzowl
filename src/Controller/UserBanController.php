<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\UserEntity;
use App\Enum\PermissionEnum;
use App\Form\Type\UserBanType;
use App\Service\UserBanService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Banning a player from league matches and lifting the ban early, each from
 * a page of its own that says what happens (docs/domain/users.md "Bans").
 */
final class UserBanController extends AbstractController
{
    public function __construct(
        private readonly UserBanService $banService,
    ) {
    }

    #[Route('/users/{id}/ban', name: 'app_user_ban', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[IsGranted(PermissionEnum::USER_BAN->value, subject: 'player')]
    public function ban(Request $request, UserEntity $player, #[CurrentUser] UserEntity $admin): Response
    {
        $running = $this->banService->runningBan($player);
        if ($running !== null) {
            // Another admin was faster, or the page was open for a while.
            return $this->render('pages/user_ban/already_banned.html.twig', [
                'player' => $player,
                'ban' => $running,
            ], new Response(status: $request->isMethod('POST') ? Response::HTTP_CONFLICT : Response::HTTP_OK));
        }

        $form = $this->createForm(UserBanType::class);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $ban = $this->banService->ban(
                $admin,
                $player,
                $form->get('reason')->getData(),
                $form->get('length')->getData(),
                $form->get('lastDay')->getData(),
            );
            if ($ban === null) {
                return $this->render('pages/user_ban/already_banned.html.twig', [
                    'player' => $player,
                    'ban' => $this->banService->runningBan($player),
                ], new Response(status: Response::HTTP_CONFLICT));
            }

            // The player page says so while the ban runs (pages/user/show.html.twig).
            return $this->redirectToRoute('app_user_show', ['id' => $player->id, 'ban' => 'placed']);
        }

        return $this->render('pages/user_ban/ban.html.twig', [
            'player' => $player,
            'form' => $form,
        ]);
    }

    #[Route('/users/{id}/ban/lift', name: 'app_user_ban_lift', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[IsGranted(PermissionEnum::USER_BAN->value, subject: 'player')]
    public function lift(Request $request, UserEntity $player, #[CurrentUser] UserEntity $admin): Response
    {
        $form = $this->createFormBuilder()->getForm();
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            // A second lift, or one after the ban ran out, counts as done.
            $this->banService->lift($admin, $player);

            return $this->redirectToRoute('app_user_show', ['id' => $player->id, 'ban' => 'lifted']);
        }

        $running = $this->banService->runningBan($player);
        if ($running === null) {
            throw $this->createNotFoundException('This player has no running ban.');
        }

        return $this->render('pages/user_ban/lift.html.twig', [
            'player' => $player,
            'ban' => $running,
            'form' => $form,
        ]);
    }
}
