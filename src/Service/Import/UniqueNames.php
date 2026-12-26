<?php

declare(strict_types=1);

namespace App\Service\Import;

use App\Service\NameFolding;

/**
 * Our names are unique without regard to case and accents; the old websites
 * were not as strict. Whoever comes first keeps the name.
 */
final class UniqueNames
{
    /** @var array<string, true> */
    private array $taken = [];

    public function __construct(private readonly int $maxLength)
    {
    }

    /**
     * @param bool $canKeep false for a name that must stay free for somebody else
     *
     * @return string the name, or with the old number added: "Name_12"
     */
    public function take(string $name, int $oldId, bool $canKeep = true): string
    {
        $unique = mb_substr($name, 0, $this->maxLength);
        while (!$canKeep || trim($unique) === '' || isset($this->taken[self::key($unique)])) {
            $canKeep = true;
            $suffix = '_' . $oldId;
            $unique = mb_substr($unique, 0, $this->maxLength - mb_strlen($suffix)) . $suffix;
        }
        $this->taken[self::key($unique)] = true;

        return $unique;
    }

    private static function key(string $name): string
    {
        // The database takes "Name" and "Name " for the same.
        return rtrim(NameFolding::fold($name));
    }
}
