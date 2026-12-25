<?php

declare(strict_types=1);

namespace App\Enum;

/** The league's own pages that exist on every website, also before anyone wrote them. */
enum FixedPageEnum: string
{
    case RULES = '/Rules/';
    case FAQ = '/FAQ/';

    public static function tryFromAddress(string $address): ?self
    {
        foreach (self::cases() as $page) {
            if (mb_strtolower($page->value) === mb_strtolower($address)) {
                return $page;
            }
        }

        return null;
    }

    public function title(): string
    {
        return match ($this) {
            self::RULES => 'Rules',
            self::FAQ => 'FAQ',
        };
    }
}
