<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\MessageFolderEnum;
use App\Enum\MessageStatusEnum;
use DateTimeImmutable;

final readonly class MessageViewData
{
    public function __construct(
        public int $id,
        /** Null for a message from the league. */
        public ?UserViewData $sender,
        public string $subject,
        public string $content,
        public MessageStatusEnum $status,
        public MessageFolderEnum $folder,
        public DateTimeImmutable $sentAt,
        /** UserViewData[] */
        public array $addressedUsers,
        /** MessageTeamRecipientViewData[] */
        public array $addressedTeams = [],
    ) {
    }
}
