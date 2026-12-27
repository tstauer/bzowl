<?php

declare(strict_types=1);

namespace App\Service;

/** One name per map, however a game server or a referee writes it. */
final class MapName
{
    public const int MAX_LENGTH = 100;

    /**
     * Without the folder and the ending of the file, which some servers send:
     * "maps/hix.bzw" is "hix". Never holds a slash. The case stays as written.
     *
     * @return string|null null when nothing is left: the map is not known
     */
    public static function clean(?string $written): ?string
    {
        $name = preg_replace('#^.*[/\\\\]#su', '', $written ?? '') ?? '';
        $name = preg_replace('#\.(bzw|conf)\s*$#iu', '', $name) ?? '';
        $name = trim(preg_replace('#[\s\p{Z}]+#u', ' ', $name) ?? '');

        return $name === '' ? null : $name;
    }
}
