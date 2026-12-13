<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\MessageFolderEnum;
use App\Enum\MessageStatusEnum;
use App\Repository\MessageRecipientRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: MessageRecipientRepository::class)]
#[ORM\Table(name: 'bzowl_message_recipient')]
class MessageRecipientEntity
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\ManyToOne(targetEntity: MessageEntity::class, inversedBy: 'recipients')]
    #[ORM\JoinColumn(nullable: false)]
    public ?MessageEntity $message = null;

    #[ORM\ManyToOne(targetEntity: UserEntity::class)]
    #[ORM\JoinColumn(nullable: false)]
    public ?UserEntity $user = null;

    #[ORM\Column(type: 'string', enumType: MessageFolderEnum::class)]
    public MessageFolderEnum $folder = MessageFolderEnum::INBOX;

    #[ORM\Column(type: 'string', enumType: MessageStatusEnum::class)]
    public MessageStatusEnum $status = MessageStatusEnum::UNREAD;

    #[ORM\Column]
    public bool $isDeleted = false;

    /** When an e-mail told the player of this message (docs/domain/messaging.md). */
    #[ORM\Column(type: Types::DATETIME_UTC_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $emailedAt = null;
}
