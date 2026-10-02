<?php

declare(strict_types=1);

namespace App\Twig\Extension;

use Symfony\Component\Asset\Packages;
use Symfony\Component\AssetMapper\AssetMapperInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Flags come from the lipis/flag-icons Composer package, which the asset mapper
 * serves as flags/<code>.svg (see config/packages/asset_mapper.yaml).
 */
final class CountryExtension extends AbstractExtension
{
    public function __construct(
        private readonly AssetMapperInterface $assetMapper,
        private readonly Packages $packages,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('country_flag_url', [$this, 'getCountryFlagUrl']),
        ];
    }

    /**
     * @param ?string $countryCode a two-letter ISO country code, e.g. "DK"
     */
    public function getCountryFlagUrl(?string $countryCode): ?string
    {
        // Only two letters, so a stored value can never point at another asset.
        if ($countryCode === null || preg_match('/^[A-Za-z]{2}$/', $countryCode) !== 1) {
            return null;
        }

        $path = 'flags/' . strtolower($countryCode) . '.svg';

        return $this->assetMapper->getAsset($path) !== null ? $this->packages->getUrl($path) : null;
    }
}
