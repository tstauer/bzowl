<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\UserEntity;
use DateTimeImmutable;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\RateLimiter\LimiterInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * A confirmation link goes to an address nobody has confirmed, so it may be a
 * stranger's. These limits keep anyone from flooding it, alone or with several
 * accounts (the user, 2026-12-13): config/packages/rate_limiter.yaml.
 */
final readonly class ConfirmationLinkLimit
{
    public function __construct(
        #[Target('confirmation_link_gap')]
        private RateLimiterFactoryInterface $gap,
        #[Target('confirmation_link_player')]
        private RateLimiterFactoryInterface $perPlayer,
        #[Target('confirmation_link_address')]
        private RateLimiterFactoryInterface $perAddress,
        #[Autowire('%kernel.secret%')]
        private string $secret,
        #[Autowire('%kernel.share_dir%')]
        private string $lockDir,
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
        // Links asked for at the same moment wait here, whoever asks: the
        // counters have no lock of their own.
        $lock = fopen($this->lockDir . '/confirmation_link.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX)) {
            throw new RuntimeException('The lock for confirmation links is not available.');
        }
        try {
            return $this->count([
                $this->gap->create((string) $user->id),
                $this->perPlayer->create((string) $user->id),
                $this->perAddress->create($this->mailboxKey($address)),
            ]);
        } finally {
            fclose($lock);
        }
    }

    /** @param list<LimiterInterface> $limits */
    private function count(array $limits): ?DateTimeImmutable
    {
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
    }

    /**
     * The same for every spelling that reaches one mailbox ("name+tag" does).
     * Hashed, since the counters outlive the player removing the address.
     */
    private function mailboxKey(string $address): string
    {
        $mailbox = (string) preg_replace('/\+[^@]*(?=@)/', '', mb_strtolower(trim($address)));

        return hash_hmac('sha256', $mailbox, $this->secret);
    }
}
