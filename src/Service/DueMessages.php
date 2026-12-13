<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\MessageRecipientEntity;
use App\Entity\UserEmailEntity;
use App\Enum\UserStatusEnum;
use App\Repository\MessageRecipientRepository;
use App\Repository\MessageRepository;
use DateTimeImmutable;

/**
 * Which private messages go into the next e-mail to a player
 * (docs/domain/messaging.md): once one has waited unread for WAIT_MINUTES,
 * everything else that waits goes along, so ten at once make one e-mail.
 *
 * A conversation the player got an e-mail about stays silent until they open
 * it: they read, delete, or answer that message or a later one. The page of a
 * later message shows the earlier ones, which stay unread on their own.
 */
final readonly class DueMessages
{
    public const int WAIT_MINUTES = 30;

    public function __construct(
        private MessageRecipientRepository $copies,
        private MessageRepository $messages,
    ) {
    }

    /** @return list<MessageRecipientEntity> the player's copies, oldest first */
    public function pick(UserEmailEntity $email, DateTimeImmutable $now): array
    {
        // An account that cannot log in cannot turn e-mails off either.
        if (!$email->isOn || $email->user->status !== UserStatusEnum::ACTIVE) {
            return [];
        }

        $waiting = $this->withoutSilentConversations($email, array_values(array_filter(
            $this->copies->findWaitingForEmail($email->user, $email->onSince),
            static fn(MessageRecipientEntity $copy): bool => \in_array($copy->message->kindFor($email->user), $email->kinds, true),
        )));

        $isDue = $waiting !== []
            && $waiting[0]->message->sentAt <= $now->modify(sprintf('-%d minutes', self::WAIT_MINUTES));

        return $isDue ? $waiting : [];
    }

    /**
     * @param list<MessageRecipientEntity> $waiting
     *
     * @return list<MessageRecipientEntity>
     */
    private function withoutSilentConversations(UserEmailEntity $email, array $waiting): array
    {
        $unopened = $waiting === [] ? [] : $this->copies->findEmailedUnopened($email->user, $email->onSince);
        if ($unopened === []) {
            return $waiting;
        }

        $opened = $this->copies->findOpenedSince(
            $email->user,
            min(array_map(intval(...), array_column($unopened, 'message'))),
            min(array_column($unopened, 'emailedAt')),
        );
        $conversations = $this->messages->findConversations([
            ...array_map(static fn(MessageRecipientEntity $copy): int => (int) $copy->message->id, $waiting),
            ...array_map(intval(...), array_column([...$unopened, ...$opened], 'message')),
        ]);

        // The newest e-mail about each conversation, and the first message in it.
        $silent = [];
        foreach ($unopened as ['message' => $message, 'emailedAt' => $emailedAt]) {
            $last = $silent[$conversations[$message]] ?? null;
            if ($last === null || $emailedAt > $last['emailedAt'] || ($emailedAt == $last['emailedAt'] && $message < $last['message'])) {
                $silent[$conversations[$message]] = ['message' => (int) $message, 'emailedAt' => $emailedAt];
            }
        }
        foreach ($opened as ['message' => $message, 'emailedAt' => $emailedAt]) {
            $last = $silent[$conversations[$message]] ?? null;
            if ($last !== null && ($message >= $last['message'] || $emailedAt == $last['emailedAt'])) {
                unset($silent[$conversations[$message]]);
            }
        }

        return array_values(array_filter(
            $waiting,
            static fn(MessageRecipientEntity $copy): bool => !isset($silent[$conversations[$copy->message->id]]),
        ));
    }
}
