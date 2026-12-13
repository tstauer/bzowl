<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\MessageKindEnum;
use App\Repository\MessageRepository;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: MessageRepository::class)]
#[ORM\Table(name: 'bzowl_message')]
#[ORM\UniqueConstraint(name: 'uniq_message_submission', columns: ['sender_id', 'submission_key'])]
class MessageEntity
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    /** Null: the league wrote it, so nobody can answer. */
    #[ORM\ManyToOne(targetEntity: UserEntity::class)]
    #[ORM\JoinColumn(nullable: true)]
    public ?UserEntity $sender = null;

    #[ORM\Column(length: 255)]
    public string $subject = '';

    #[ORM\Column(type: Types::TEXT, length: 65535)]
    public string $content = '';

    #[ORM\Column(type: Types::DATETIME_UTC_IMMUTABLE)]
    public DateTimeImmutable $sentAt;

    /**
     * @var Collection<int, MessageRecipientEntity>
     */
    #[ORM\OneToMany(targetEntity: MessageRecipientEntity::class, mappedBy: 'message', cascade: ['persist', 'remove'])]
    public Collection $recipients;

    /**
     * @var Collection<int, TeamEntity>
     * The "Header" List (Teams).
     * Corresponds to table: pmsystem_msg_recipients_teams
     */
    #[ORM\ManyToMany(targetEntity: TeamEntity::class)]
    #[ORM\JoinTable(name: 'bzowl_message_addressed_teams')]
    public Collection $addressedTeams;

    /**
     * @var Collection<int, UserEntity>
     * The "Header" List (Users).
     */
    #[ORM\ManyToMany(targetEntity: UserEntity::class)]
    #[ORM\JoinTable(name: 'bzowl_message_addressed_users')]
    public Collection $addressedUsers;

    #[ORM\ManyToOne(targetEntity: self::class)]
    #[ORM\JoinColumn(nullable: true)]
    public ?self $parent = null;

    // A hash of the one-time key of the form that sent the message and what was sent
    // (SubmissionKeyType), unique per sender: the same form sent twice must not reach every
    // recipient twice, while a form changed after sending is a new message. Null for
    // notices the website sends itself and for messages sent before the key existed.
    #[ORM\Column(length: 32, nullable: true)]
    public ?string $submissionKey = null;

    /** The website wrote it, perhaps in a player's name: only what a person writes has a one-time key. */
    public bool $isAutomatic {
        get => $this->submissionKey === null;
    }

    public function __construct()
    {
        $this->recipients = new ArrayCollection();
        $this->addressedTeams = new ArrayCollection();
        $this->addressedUsers = new ArrayCollection();
        $this->sentAt = new DateTimeImmutable();
    }

    /** What the message is to a player who got it; to them and to their team counts as to them. */
    public function kindFor(UserEntity $player): MessageKindEnum
    {
        return match (true) {
            $this->isAutomatic => MessageKindEnum::AUTOMATIC,
            $this->addressedUsers->contains($player) => MessageKindEnum::PERSONAL,
            default => MessageKindEnum::TEAM,
        };
    }

    public function addRecipient(MessageRecipientEntity $recipient): self
    {
        if (!$this->recipients->contains($recipient)) {
            $this->recipients->add($recipient);
            $recipient->message = $this;
        }

        return $this;
    }
}
