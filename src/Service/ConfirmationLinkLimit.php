<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\UserEntity;
use DateTimeImmutable;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * A confirmation link goes to an address nobody has confirmed, so it may be a
 * stranger's. These limits keep anyone from flooding it, alone or with several
 * accounts (the user, 2026-12-13): config/packages/rate_limiter.yaml.
 */
final readonly class ConfirmationLinkLimit
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        #[Target('confirmation_link_gap')]
        private RateLimiterFactoryInterface $gap,
        #[Target('confirmation_link_player')]
        private RateLimiterFactoryInterface $perPlayer,
        #[Target('confirmation_link_address')]
        private RateLimiterFactoryInterface $perAddress,
    ) {
    }

    /**
     * Counts a link that is about to be sent. Nothing is counted when one of
     * the limits refuses it.
     *
     * @return DateTimeImmutable|null null: send it; otherwise when the next one may go out
     */
    public function claim(UserEntity $user, string $address): ?DateTimeImmutable
    {
        return $this->entityManager->wrapInTransaction(function () use ($user, $address): ?DateTimeImmutable {
            // Presses sent at the same moment wait here, so each one is counted.
            $this->entityManager->lock($user, LockMode::PESSIMISTIC_WRITE);

            $limits = [
                $this->gap->create((string) $user->id),
                $this->perPlayer->create((string) $user->id),
                $this->perAddress->create(mb_strtolower(trim($address))),
            ];
            $next = null;
            foreach ($limits as $limit) {
                $state = $limit->consume(0);
                if ($state->getRemainingTokens() === 0) {
                    $next = max($next, $state->getRetryAfter());
                }
            }
            if ($next !== null) {
                return $next;
            }
            foreach ($limits as $limit) {
                $limit->consume();
            }

            return null;
        });
    }
}
