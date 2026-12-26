<?php

declare(strict_types=1);

namespace App\Service\Import;

use App\Service\NameFolding;
use Symfony\Component\Intl\Countries;

/** An old website stored countries by their English names, some of them from before a country changed it. */
final class OldCountryNames
{
    /** Names Symfony spells in another way. */
    private const array OTHER_NAMES = [
        'czech republic' => 'CZ',
        'democratic republic of the congo' => 'CD',
        'east timor' => 'TL',
        'federated states of micronesia' => 'FM',
        'macedonia' => 'MK',
        'myanmar' => 'MM',
        'palestine' => 'PS',
        "people's republic of china" => 'CN',
        'republic of china' => 'TW',
        'republic of the congo' => 'CG',
        'saint vincent and the grenadines' => 'VC',
        'swaziland' => 'SZ',
        'turkey' => 'TR',
    ];

    /** @var array<string, string>|null name => code */
    private ?array $codes = null;

    public function code(string $name): ?string
    {
        if ($this->codes === null) {
            $this->codes = self::OTHER_NAMES;
            foreach (Countries::getNames('en') as $code => $known) {
                $this->codes[self::key($known)] = $code;
            }
        }

        return $this->codes[self::key($name)] ?? null;
    }

    private static function key(string $name): string
    {
        return strtr(NameFolding::fold($name), [' & ' => ' and ', 'st. ' => 'saint ']);
    }
}
