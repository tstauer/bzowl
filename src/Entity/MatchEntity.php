<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\MatchTypeEnum;
use App\Service\MapName;
use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity()]
#[ORM\Table(name: 'bzowl_match')]
#[ORM\UniqueConstraint(name: 'uniq_match_submission', columns: ['created_by', 'submission_key'])]
class MatchEntity
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column(type: Types::DATETIME_UTC_IMMUTABLE)]
    public DateTimeImmutable $timestamp;

    #[ORM\Column(type: Types::DATEINTERVAL)]
    public DateInterval $duration;

    // Official by default: legacy rows predate the column and were all rated.
    #[ORM\Column(length: 10, enumType: MatchTypeEnum::class, options: ['default' => 'official'])]
    public MatchTypeEnum $type = MatchTypeEnum::OFFICIAL;

    // From the game server's report or typed by a referee, as MapName::clean() leaves it.
    // Null when nobody said it. What the server sent stays on its receipt.
    #[ORM\Column(length: MapName::MAX_LENGTH, nullable: true)]
    public ?string $map = null;

    // Where it was played, from the report or a referee. Null when nobody said it, or once
    // the server was deleted. For the match page only: a list would ask once per server.
    #[ORM\ManyToOne(targetEntity: ServerEntity::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    public ?ServerEntity $server = null;

    /** @var Collection<int, MatchResultEntity> */
    #[ORM\OneToMany(targetEntity: MatchResultEntity::class, mappedBy: 'match', cascade: ['persist', 'remove'], orphanRemoval: true)]
    public Collection $results;

    // Who entered the match and when, set once and never changed: a match entered weeks
    // after it was played still rewrites every later rating, so the entry must stay
    // visible after any correction. Readonly, so no form or edit can overwrite it.
    // Unidirectional for the same reason as lastModifiedBy below.
    #[ORM\ManyToOne(targetEntity: UserEntity::class)]
    #[ORM\JoinColumn(name: 'created_by', referencedColumnName: 'id', nullable: false)]
    public readonly UserEntity $createdBy;

    #[ORM\Column(type: Types::DATETIME_UTC_IMMUTABLE)]
    public readonly DateTimeImmutable $createdAt;

    // A hash of the new-match form's one-time key and what was sent (SubmissionKeyType),
    // unique per user who entered the match: the same form sent twice must not store and rate
    // it twice, while a form changed after sending is the next match. Null for matches from
    // game servers and for matches entered before the key existed.
    #[ORM\Column(length: 32, nullable: true)]
    public ?string $submissionKey = null;

    // Many matches point at the same editor; a unique constraint here would break the
    // second edit by the same user. Deliberately unidirectional: UserEntity must not
    // grow a lazy-loaded collection of every match someone ever touched.
    #[ORM\ManyToOne(targetEntity: UserEntity::class)]
    #[ORM\JoinColumn(name: 'last_modified_by', referencedColumnName: 'id')]
    private ?UserEntity $lastModifiedBy = null;

    // Nullable: legacy matches only know who entered them (userid import), never when.
    #[ORM\Column(type: Types::DATETIME_UTC_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $lastModifiedAt = null;

    /**
     * @param UserEntity             $createdBy who enters the match: a logged-in user, or the
     *                                          technical user of an API client
     * @param DateTimeImmutable      $createdAt when it was entered; now by default, an earlier
     *                                          time for fixtures
     */
    public function __construct(
        UserEntity $createdBy,
        DateTimeImmutable $createdAt = new DateTimeImmutable('now', new DateTimeZone('UTC')),
    ) {
        $this->createdBy = $createdBy;
        $this->createdAt = $createdAt;

        // In UTC like every stored date: the match form is pinned to UTC and refuses
        // a default in the server's own zone.
        $this->timestamp = new DateTimeImmutable('now', new DateTimeZone('UTC'));

        // default is 30 minutes
        $this->duration = new DateInterval('PT30M');

        $this->results = new ArrayCollection();
    }

    public function getLastModifiedBy(): ?UserEntity
    {
        return $this->lastModifiedBy;
    }

    public function setLastModifiedBy(?UserEntity $user): self
    {
        $this->lastModifiedBy = $user;

        return $this;
    }

    public function getLastModifiedAt(): ?DateTimeImmutable
    {
        return $this->lastModifiedAt;
    }

    public function setLastModifiedAt(?DateTimeImmutable $lastModifiedAt): self
    {
        $this->lastModifiedAt = $lastModifiedAt;

        return $this;
    }

    public function addResult(MatchResultEntity $result): self
    {
        if (!$this->results->contains($result)) {
            $this->results->add($result);
            $result->match = $this;
        }

        return $this;
    }

    public function removeResult(MatchResultEntity $result): self
    {
        // Deliberately no match = null on the removed result: orphanRemoval
        // schedules it for deletion, and the audit listener still needs the
        // back-reference to stamp the match a team was removed from.
        $this->results->removeElement($result);

        return $this;
    }
}
