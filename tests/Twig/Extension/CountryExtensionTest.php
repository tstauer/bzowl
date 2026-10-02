<?php

declare(strict_types=1);

namespace App\Tests\Twig\Extension;

use App\Twig\Extension\CountryExtension;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Intl\Countries;

/**
 * A player picks a country from the list on the profile form. Every country on
 * that list must have a flag, so no player ends up with an empty box. The flags
 * come from the lipis/flag-icons Composer package.
 */
final class CountryExtensionTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function countryCodes(): iterable
    {
        foreach (Countries::getCountryCodes() as $code) {
            yield $code => [$code];
        }
    }

    #[DataProvider('countryCodes')]
    public function testEveryCountryOnTheFormHasAFlag(string $code): void
    {
        $url = $this->extension()->getCountryFlagUrl($code);

        self::assertNotNull($url, sprintf('No flag for %s (%s).', $code, Countries::getName($code)));
        self::assertMatchesRegularExpression('#/flags/' . strtolower($code) . '-[\w-]+\.svg$#', $url);
    }

    public function testDenmarkGetsTheDanishFlag(): void
    {
        self::assertMatchesRegularExpression('#/flags/dk-[\w-]+\.svg$#', (string) $this->extension()->getCountryFlagUrl('DK'));
    }

    public function testNoFlagWithoutAKnownCountry(): void
    {
        $extension = $this->extension();

        self::assertNull($extension->getCountryFlagUrl(null));
        self::assertNull($extension->getCountryFlagUrl(''));
        self::assertNull($extension->getCountryFlagUrl('ZZ'));
        // Codes only, never paths, so "../" can't reach other assets.
        self::assertNull($extension->getCountryFlagUrl('../app'));
    }

    private function extension(): CountryExtension
    {
        return self::getContainer()->get(CountryExtension::class);
    }
}
