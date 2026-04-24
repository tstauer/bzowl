<?php

declare(strict_types=1);

namespace App\Twig;

use App\Enum\ThemeEnum;
use App\Subscriber\ThemeSubscriber;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Attribute\AsTwigFunction;

final readonly class ThemeExtension
{
    public function __construct(
        private RequestStack $requestStack,
    ) {
    }

    #[AsTwigFunction('theme_current')]
    public function getCurrentTheme(): string
    {
        $default = ThemeEnum::getDefault()->value;

        $request = $this->requestStack->getMainRequest();
        if (!$request instanceof Request) {
            return $default;
        }

        $theme = $request->headers->get(ThemeSubscriber::THEME_HEADER_NAME, $default);

        if (ThemeEnum::tryFrom($theme) === null) {
            return $default;
        }

        return $theme;
    }

    #[AsTwigFunction('theme_choices')]
    public function getThemeChoices(): array
    {
        return array_map(static function (ThemeEnum $theme) {
            return $theme->value;
        }, ThemeEnum::cases());
    }
}
