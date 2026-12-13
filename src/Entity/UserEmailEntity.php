<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\MessageKindEnum;
use App\Repository\UserEmailRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A player's e-mail address and what they want e-mails about. Only players who
 * entered an address have a row. Kept out of bzowl_user on purpose: that row is
 * read on every request and shown to others, the address is for nobody else.
 */
#[ORM\Entity(repositoryClass: UserEmailRepository::class)]
#[ORM\Table(name: 'bzowl_user_email')]
class UserEmailEntity
{
    /** How long a confirmation link works; an address not confirmed by then is deleted. */
    public const int CONFIRM_DAYS = 7;

    /** The confirmed address. It stays when e-mails are off, so one press turns them on again. */
    #[ORM\Column(type: Types::STRING, length: 254, nullable: true)]
    public ?string $address = null;

    /** Null: off. Older messages are never e-mailed. */
    #[ORM\Column(type: Types::DATETIME_UTC_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $onSince = null;

    /** Entered, but nobody opened the link there yet. */
    #[ORM\Column(type: Types::STRING, length: 254, nullable: true)]
    public ?string $pendingAddress = null;

    /** When the newest link was sent; only that one works. */
    #[ORM\Column(type: Types::DATETIME_UTC_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $pendingSince = null;

    /** @var list<MessageKindEnum> */
    #[ORM\Column(type: Types::SIMPLE_ARRAY, length: 100, enumType: MessageKindEnum::class)]
    public array $kinds = [MessageKindEnum::PERSONAL, MessageKindEnum::TEAM, MessageKindEnum::AUTOMATIC];

    public bool $isOn {
        get => $this->address !== null && $this->onSince !== null;
    }

    public ?DateTimeImmutable $pendingUntil {
        get => $this->pendingSince?->modify(sprintf('+%d days', self::CONFIRM_DAYS));
    }

    public function __construct(
        #[ORM\Id]
        #[ORM\OneToOne(targetEntity: UserEntity::class)]
        #[ORM\JoinColumn(name: 'user_id', nullable: false, onDelete: 'CASCADE')]
        public UserEntity $user,
    ) {
    }

    public function dropPending(): void
    {
        $this->pendingAddress = null;
        $this->pendingSince = null;
    }
}
