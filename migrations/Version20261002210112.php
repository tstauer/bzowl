<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Symfony\Component\Intl\Countries;

final class Version20261002210112 extends AbstractMigration
{
    /**
     * Country names from the legacy flag files that differ from the English
     * names Symfony Intl uses, e.g. legacy "Turkey" is "Türkiye" in Intl.
     * Abkhazia, Kosovo, Nagorno-Karabakh, Somaliland, South Ossetia,
     * Transnistria, and Northern Cyprus have no code on the country list, so
     * they are left out on purpose.
     */
    private const array LEGACY_NAMES = [
        'antigua and barbuda' => 'AG',
        'bosnia and herzegovina' => 'BA',
        "cote d'ivoire" => 'CI',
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
        'saint kitts and nevis' => 'KN',
        'saint lucia' => 'LC',
        'saint vincent and the grenadines' => 'VC',
        'sao tome and principe' => 'ST',
        'swaziland' => 'SZ',
        'trinidad and tobago' => 'TT',
        'turkey' => 'TR',
    ];

    public function getDescription(): string
    {
        return 'Add bzowl_user.country (two-letter ISO code, e.g. "DK") and fill it from the free-text location';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE bzowl_user ADD country CHAR(2) DEFAULT NULL');
    }

    /**
     * Runs after the column exists. The location column stays as it is, so a
     * value that matches no country is kept and listed in the output.
     */
    public function postUp(Schema $schema): void
    {
        $codes = self::LEGACY_NAMES;
        foreach (Countries::getNames('en') as $code => $name) {
            $codes[mb_strtolower($name)] = $code;
            $codes[strtolower($code)] = $code;
        }

        // The legacy "no country" choice: those players simply have no country.
        $noCountry = 'here be dragons';

        $unmatched = [];
        $locations = $this->connection->fetchFirstColumn("SELECT DISTINCT location FROM bzowl_user WHERE location IS NOT NULL AND TRIM(location) <> ''");
        foreach ($locations as $location) {
            $key = mb_strtolower(trim($location));
            if ($key === $noCountry) {
                continue;
            }
            $code = $codes[$key] ?? null;
            if ($code === null) {
                $unmatched[] = $location;
                continue;
            }
            $this->connection->executeStatement('UPDATE bzowl_user SET country = ? WHERE location = ?', [$code, $location]);
        }

        if ($unmatched !== []) {
            $this->write(sprintf('No country found for these locations (kept as they are): "%s"', implode('", "', $unmatched)));
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE bzowl_user DROP country');
    }
}
