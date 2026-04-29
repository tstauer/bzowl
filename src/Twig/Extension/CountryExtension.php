<?php

declare(strict_types=1);

namespace App\Twig\Extension;

use Symfony\Component\Asset\Packages;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class CountryExtension extends AbstractExtension
{
    public function __construct(
        private readonly Packages $packages
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('country_flag_url', [$this, 'getCountryFlagUrl']),
        ];
    }

    public function getCountryFlagUrl(?string $location): ?string
    {
        if ($location === null || $location === '') {
            return null;
        }

        static $flagMap = null;
        if ($flagMap === null) {
            $flagMap = [];
            $dir = __DIR__ . '/../../../assets/images/flags';
            if (is_dir($dir)) {
                $files = scandir($dir);
                foreach ($files as $file) {
                    if (str_ends_with($file, '.png')) {
                        $name = str_replace('Flag_of_', '', $file);
                        $name = substr($name, 0, -4);
                        $name = str_replace('_', ' ', $name);
                        $flagMap[strtolower($name)] = $file;
                    }
                }
            }
        }

        $locationLower = strtolower(trim($location));

        if (isset($flagMap[$locationLower])) {
            return $this->packages->getUrl('images/flags/' . $flagMap[$locationLower]);
        }

        return null;
    }
}
