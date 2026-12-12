<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\MessageFolderEnum;
use App\Enum\MessageStatusEnum;
use DateTimeImmutable;

final readonly class MessageViewData
{
    private const int SNIPPET_LENGTH = 160;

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

    /** How the text begins, on one line, for the list; its width cuts it earlier. */
    public function snippet(): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $this->content));

        return mb_strlen($text) <= self::SNIPPET_LENGTH ? $text : rtrim(mb_substr($text, 0, self::SNIPPET_LENGTH)) . '…';
    }
}
