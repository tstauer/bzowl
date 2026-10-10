<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ServerApiTokenRepository;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * The token a game server sends to report matches.
 *
 * A table of its own, not a column on the server: the server forms and lists
 * never load it, so a token can not leak through them. Only a hash is stored;
 * the token itself is shown once, when it is issued.
 */
#[ORM\Entity(repositoryClass: ServerApiTokenRepository::class)]
#[ORM\Table(name: 'bzowl_server_api_token')]
class ServerApiTokenEntity
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    // One token per server: issuing a new one replaces the old one.
    // The token goes when its server is deleted.
    #[ORM\OneToOne(targetEntity: ServerEntity::class)]
    #[ORM\JoinColumn(nullable: false, unique: true, onDelete: 'CASCADE')]
    public ServerEntity $server;

    /** SHA-256 of the token, as 64 hex characters. */
    #[ORM\Column(type: Types::ASCII_STRING, length: 64, unique: true)]
    public string $tokenHash;

    #[ORM\Column(type: Types::DATETIME_UTC_IMMUTABLE)]
    public DateTimeImmutable $createdAt;

    public function __construct(ServerEntity $server, string $tokenHash)
    {
        $this->server = $server;
        $this->tokenHash = $tokenHash;
        $this->createdAt = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }
}
