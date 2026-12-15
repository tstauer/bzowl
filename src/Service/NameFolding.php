<?php

declare(strict_types=1);

namespace App\Service;

use LogicException;
use Transliterator;

/** Spelling that does not count when a list is searched by a name. */
final class NameFolding
{
    /**
     * Case and accents do not count, so "lokke" finds "Løkke". Taking the marks
     * off decomposed letters is not enough: ø and ł do not decompose.
     */
    public static function fold(string $name): string
    {
        static $folding = null;
        $folding ??= Transliterator::create('Latin-ASCII; Lower') ?? throw new LogicException('ICU lacks Latin-ASCII.');

        return $folding->transliterate($name) ?: $name;
    }

    public static function contains(string $name, string $text): bool
    {
        return str_contains(self::fold($name), self::fold($text));
    }
}
