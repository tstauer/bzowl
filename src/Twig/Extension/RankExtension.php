<?php

declare(strict_types=1);

namespace App\Twig\Extension;

use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * The league's rank images (assets/images/ranks/{step}.svg) written into the
 * page: each file's SVG without its title, so nothing is loaded that could
 * fail and the theme fills its path (components/_rank.scss). The title stays
 * in the file; in the page it would be an English tooltip and part of the
 * row's text, while the number beside the image already says it
 * (design/daylight/README.md "Rank image written into the page").
 *
 * A missing or broken file fails loudly, never as an empty place. Files are
 * read once per request, nothing is cached beyond it.
 */
final class RankExtension extends AbstractExtension
{
    /** One image per 100 points: below 800 shares 700, 1900 and above share 1900. */
    private const int LOWEST = 700;
    private const int HIGHEST = 1900;
    private const int STEP = 100;

    /** @var array<int, string> */
    private array $svgs = [];

    public function __construct(
        #[Autowire('%kernel.project_dir%/assets/images/ranks')]
        private readonly string $directory,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('rank_svg', [$this, 'rankSvg'], ['is_safe' => ['html']]),
            new TwigFunction('rank_steps', [$this, 'rankSteps']),
            new TwigFunction('rank_step', [$this, 'rankStep']),
        ];
    }

    /**
     * @param mixed $step 700 to 1900 in hundreds; anything else is refused, so
     *                    no other file can be read
     */
    public function rankSvg(mixed $step): string
    {
        if (!\is_int($step) || $step < self::LOWEST || $step > self::HIGHEST || $step % self::STEP !== 0) {
            throw new InvalidArgumentException(sprintf('No rank image for step %s.', var_export($step, true)));
        }

        return $this->svgs[$step] ??= $this->read($step);
    }

    /** @return list<int> every step that has an image, lowest first */
    public function rankSteps(): array
    {
        return range(self::LOWEST, self::HIGHEST, self::STEP);
    }

    /** The step whose image a rating shows: 1200 to 1299 shows 1200. */
    public function rankStep(int $score): int
    {
        return max(self::LOWEST, min(self::HIGHEST, intdiv($score, self::STEP) * self::STEP));
    }

    private function read(int $step): string
    {
        $path = $this->directory . '/' . $step . '.svg';
        $file = is_file($path) ? file_get_contents($path) : false;
        if ($file === false) {
            throw new RuntimeException(sprintf('The rank image %s is missing.', $path));
        }

        $svg = preg_replace('#<title\b[^>]*>.*?</title>#s', '', trim($file));
        if ($svg === null || !str_starts_with($svg, '<svg')) {
            throw new RuntimeException(sprintf('The rank image %s is not a plain SVG.', $path));
        }

        return $svg;
    }
}
