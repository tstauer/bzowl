<?php

declare(strict_types=1);

namespace App\Tests\Twig;

use App\Enum\ThemeEnum;
use App\Subscriber\ThemeSubscriber;
use App\Twig\ThemeExtension;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The web server hands the visitor's theme cookie to the app as a request
 * header. A visitor without a usable choice gets the default theme. Which theme
 * that is, is named in tests/Application/LayoutThemeTest.php.
 */
final class ThemeExtensionTest extends TestCase
{
    /**
     * @return iterable<string, array{ThemeEnum}>
     */
    public static function themes(): iterable
    {
        foreach (ThemeEnum::cases() as $theme) {
            yield $theme->value => [$theme];
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unusableChoices(): iterable
    {
        // The web server sends the header empty when there is no cookie.
        yield 'no cookie' => [''];
        yield 'a name that is no theme' => ['nonsense'];
        yield 'a theme in the wrong case' => ['DARK'];
    }

    #[DataProvider('themes')]
    public function testAChosenThemeIsKept(ThemeEnum $theme): void
    {
        self::assertSame($theme->value, $this->themeFor($this->requestWithTheme($theme->value)));
    }

    #[DataProvider('unusableChoices')]
    public function testAnUnusableChoiceFallsBackToTheDefault(string $choice): void
    {
        self::assertSame(ThemeEnum::getDefault()->value, $this->themeFor($this->requestWithTheme($choice)));
    }

    public function testARequestWithoutTheHeaderGetsTheDefault(): void
    {
        self::assertSame(ThemeEnum::getDefault()->value, $this->themeFor(new Request()));
    }

    public function testTheDefaultAppliesOutsideARequest(): void
    {
        // A template rendered by a console command or a worker has no request.
        self::assertSame(ThemeEnum::getDefault()->value, $this->themeFor(null));
    }

    private function requestWithTheme(string $theme): Request
    {
        $request = new Request();
        $request->headers->set(ThemeSubscriber::THEME_HEADER_NAME, $theme);

        return $request;
    }

    private function themeFor(?Request $request): string
    {
        $requestStack = new RequestStack();
        if ($request !== null) {
            $requestStack->push($request);
        }

        return (new ThemeExtension($requestStack))->getCurrentTheme();
    }
}
