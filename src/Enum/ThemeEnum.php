<?php

namespace App\Enum;

enum ThemeEnum: string
{
    case DARK = 'dark';
    case LIGHT_BLUE = 'skyblue';
    case SNOW = 'snow';

    public static function getDefault(): self
    {
        return self::LIGHT_BLUE;
    }
}
