<?php

declare(strict_types=1);

namespace App\Service\Import;

use LogicException;
use Transliterator;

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

    /**
     * The same for names the database takes for the same. It ignores accents
     * in every script and a space at the end, reads "ß" as one "s", and does
     * not tell characters above U+FFFF apart, such as emoji.
     *
     * https://dev.mysql.com/doc/refman/8.4/en/charset-unicode-sets.html
     */
    public static function key(string $name): string
    {
        static $folding = null;
        $folding ??= Transliterator::create('NFD; [:Nonspacing Mark:] Remove; NFC; Latin-ASCII; Upper')
            ?? throw new LogicException('ICU lacks Latin-ASCII.');

        $name = (string) preg_replace(['/ß/u', '/[\x{10000}-\x{10FFFF}]/u'], ['s', "\u{FFFD}"], $name);

        return rtrim($folding->transliterate($name) ?: $name);
    }
}
