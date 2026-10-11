<?php

declare(strict_types=1);

namespace App\Enum;

enum ThemeEnum: string
{
    case DARK = 'dark';
    case SIX_TIMES_SEVEN = '6x7';
    case FORTY_TWO = '42';
    case SNOW = 'snow';
    case WHITE = 'white';
    case LIGHT_BLUE = 'skyblue';
    case EGG_SHELL = 'eggshell';
    case CREAM = 'cream';
    case SIMPLE_ORANGE = 'simple-orange';
    case FABULOUS = 'fabulous';
    case BLOSSOM = 'blossom';
    case DAYLIGHT = 'daylight';

    public static function getDefault(): self
    {
        return self::DAYLIGHT;
    }
}
