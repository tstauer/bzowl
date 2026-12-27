<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\MapAliasRepository;
use App\Service\MapName;
use App\Service\NameFolding;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** One name of a map counts as another (App\Service\MapRules). */
#[ORM\Entity(repositoryClass: MapAliasRepository::class)]
#[ORM\Table(name: 'bzowl_map_alias')]
class MapAliasEntity
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public private(set) ?int $id = null;

    #[ORM\Column(length: MapName::MAX_LENGTH)]
    public private(set) string $alias;

    /**
     * SHA-256 of the folded alias: a name has one rule, whatever its case. Not the
     * folded name itself, as folding can lengthen it, and the database takes more
     * letters for the same than NameFolding does.
     */
    #[ORM\Column(type: Types::ASCII_STRING, length: 64, unique: true)]
    private string $aliasKey;

    /** Not an alias when the rule was made; may become one later. */
    #[ORM\Column(length: MapName::MAX_LENGTH)]
    public private(set) string $name;

    public function __construct(string $alias, string $name)
    {
        $this->alias = $alias;
        $this->aliasKey = hash('sha256', NameFolding::fold($alias));
        $this->name = $name;
    }
}
