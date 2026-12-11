<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * The rows per page of the rating list on the team page the reader can
 * choose. No page holds more than the largest (docs/design/daylight.md
 * "Rating ledger pages").
 */
enum LedgerRowsEnum: int
{
    case TWENTY = 20;
    case FIFTY = 50;
    case HUNDRED = 100;

    public const self DEFAULT = self::HUNDRED;

    /** A value from the address; anything but a choice gives the default. */
    public static function fromQuery(?string $value): self
    {
        foreach (self::cases() as $case) {
            if ((string) $case->value === $value) {
                return $case;
            }
        }

        return self::DEFAULT;
    }
}
