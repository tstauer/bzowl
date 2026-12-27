<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\MatchReportRepository;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * The receipt for a match a game server reported.
 *
 * A game server repeats a report when it got no answer. The receipt maps the
 * server's own id for the match to the stored match, so a repeat finds it and
 * stores nothing new. The unique id is also what decides when two requests
 * with the same report arrive together: the database lets one of them in.
 *
 * The receipt is kept for good, also when its match is deleted: a repeat that
 * was still waiting on a game server must not bring a deleted match back.
 *
 * It also holds what a dispute may need and the match itself has no place for:
 * which server sent the match and from which address, the map, and the name of
 * the recording.
 */
#[ORM\Entity(repositoryClass: MatchReportRepository::class)]
#[ORM\Table(name: 'bzowl_match_report')]
class MatchReportEntity
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    /** The UUID the game server gave the match when it started. */
    #[ORM\Column(type: Types::ASCII_STRING, length: 36, unique: true)]
    public string $reportId;

    /**
     * SHA-256 of what the report said (ReportData::fingerprint()). The same id
     * with another fingerprint is a different report, not a repeat.
     */
    #[ORM\Column(type: Types::ASCII_STRING, length: 64)]
    public string $contentHash;

    // Null once the match was deleted: the database clears it, the receipt stays.
    #[ORM\OneToOne(targetEntity: MatchEntity::class)]
    #[ORM\JoinColumn(nullable: true, unique: true, onDelete: 'SET NULL')]
    public ?MatchEntity $match;

    // Nullable: the receipt stays when its server is deleted later.
    #[ORM\ManyToOne(targetEntity: ServerEntity::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    public ?ServerEntity $server;

    /**
     * Where the request came from. The website does not check it against the
     * server entry; it is kept to be sure afterwards which machine used a
     * token. 45 characters hold any IPv6 address.
     */
    #[ORM\Column(type: Types::ASCII_STRING, length: 45, nullable: true)]
    public ?string $senderAddress = null;

    /** As the server sent it. The match has the clean name, which a referee may correct. */
    #[ORM\Column(type: Types::STRING, length: 100, nullable: true)]
    public ?string $map = null;

    /** The file name on the game server. Null when the match was not recorded. */
    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    public ?string $recording = null;

    #[ORM\Column(type: Types::DATETIME_UTC_IMMUTABLE)]
    public DateTimeImmutable $receivedAt;

    public function __construct(string $reportId, string $contentHash, MatchEntity $match, ServerEntity $server)
    {
        $this->reportId = $reportId;
        $this->contentHash = $contentHash;
        $this->match = $match;
        $this->server = $server;
        $this->receivedAt = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }
}
