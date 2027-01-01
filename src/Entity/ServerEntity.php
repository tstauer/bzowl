<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ServerRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use InvalidArgumentException;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: ServerRepository::class)]
#[ORM\Table(name: 'bzowl_server')]
#[ORM\UniqueConstraint(columns: ['host', 'port'])]
#[UniqueEntity(fields: ['name'], message: 'Another server has this name. Choose another name.')]
#[UniqueEntity(fields: ['host', 'port'], message: 'Another server has this host and port. Change one of them.')]
class ServerEntity
{
    private const int BZFLAG_STANDARD_PORT = 5154;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private(set) ?int $id = null;

    #[Assert\Length(max: 100)]
    #[ORM\Column(type: Types::STRING, length: 100, unique: true)]
    public string $name = '';

    #[Assert\Length(max: 180)]
    #[ORM\Column(type: Types::STRING, length: 180)]
    public string $owner = '';

    // RFC 1035 limits domain names to 255 characters
    #[Assert\Length(max: 255)]
    #[ORM\Column(type: Types::ASCII_STRING, length: 255)]
    public string $host = '';

    #[Assert\PositiveOrZero]
    #[ORM\Column(type: Types::INTEGER, options: ['default' => self::BZFLAG_STANDARD_PORT, 'unsigned' => true])]
    public int $port = self::BZFLAG_STANDARD_PORT {
        get => $this->port;
        set {
            if ($value < 0) {
                throw new InvalidArgumentException('Port number cannot be negative.');
            }
            $this->port = $value;
        }
    }

    #[Assert\PositiveOrZero]
    #[ORM\Column(type: Types::INTEGER, options: ['default' => 0, 'unsigned' => true])]
    public int $currentPlayers = 0 {
        set {
            if ($value < 0) {
                throw new InvalidArgumentException('Player count cannot be negative.');
            }
            $this->currentPlayers = $value;
        }
    }

    /**
     * Who played at the last answer, by callsign, for "Online now". Matched to
     * accounts by name: the tracker watches the league's own servers only
     * (the user, 2026-12-11).
     *
     * @var list<string>
     */
    #[ORM\Column(type: Types::JSON)]
    public array $currentCallsigns = [];

    #[ORM\Column(type: Types::DATETIME_UTC_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $lastPlayerUpdate = null;

    public function __construct()
    {
        $this->lastPlayerUpdate = new DateTimeImmutable();
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'owner' => $this->owner,
            'host' => $this->host,
            'port' => $this->port,
            'currentPlayers' => $this->currentPlayers,
            // The date itself: templates format it (time_tag), with its time zone.
            'lastPlayerUpdate' => $this->lastPlayerUpdate,
        ];
    }
}
