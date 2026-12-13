<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\UserEntity;
use App\Service\ConfirmationLinkLimit;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\CacheStorage;
use Symfony\Component\Yaml\Yaml;

/** Nobody can flood a mailbox with confirmation links (the user, 2026-12-13), with the limits of production. */
final class ConfirmationLinkLimitTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/link-limit-' . bin2hex(random_bytes(5));
        new Filesystem()->mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->dir);
    }

    public static function limit(string $dir): ConfirmationLinkLimit
    {
        $limits = Yaml::parseFile(\dirname(__DIR__, 2) . '/config/packages/rate_limiter.yaml')['framework']['rate_limiter'];
        $storage = new CacheStorage(new FilesystemAdapter('', 0, $dir));
        $factory = static fn(string $name): RateLimiterFactory => new RateLimiterFactory(['id' => $name] + $limits[$name], $storage);

        return new ConfirmationLinkLimit(
            $factory('confirmation_link_gap'),
            $factory('confirmation_link_player'),
            $factory('confirmation_link_address'),
            'secret',
            $dir,
        );
    }

    public static function player(int $id): UserEntity
    {
        $player = new UserEntity();
        $player->id = $id;

        return $player;
    }

    public function testManyAccountsAtTheSameMomentGetThreeLinksThrough(): void
    {
        $code = sprintf(
            'require %s; $limit = %s::limit(%s); time_sleep_until(%F); for ($i = 0; $i < 5; ++$i) { echo $limit->claim(%2$s::player((int) $argv[1] * 10 + $i), "one@example.org") === null ? "sent " : "refused "; }',
            var_export(\dirname(__DIR__, 2) . '/vendor/autoload.php', true),
            '\\' . self::class,
            var_export($this->dir, true),
            microtime(true) + 1.5,
        );
        $processes = [];
        for ($n = 1; $n <= 8; ++$n) {
            $process = proc_open([\PHP_BINARY, '-r', $code, '--', (string) $n], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            self::assertIsResource($process);
            $processes[] = [$process, $pipes];
        }
        $answers = [];
        foreach ($processes as [$process, $pipes]) {
            $output = (string) stream_get_contents($pipes[1]);
            $answers = [...$answers, ...preg_split('/\s+/', $output, flags: \PREG_SPLIT_NO_EMPTY)];
            self::assertSame(0, proc_close($process), $output);
        }

        self::assertSame(['refused' => 37, 'sent' => 3], $this->counted($answers));
    }

    #[TestWith(['ONE@Example.org'])]
    #[TestWith([' one@example.org '])]
    #[TestWith(['one+again@example.org'])]
    public function testAnotherSpellingOfTheSameMailboxCounts(string $spelling): void
    {
        $limit = self::limit($this->dir);
        for ($id = 1; $id <= 3; ++$id) {
            self::assertNull($limit->claim(self::player($id), 'one@example.org'));
        }

        self::assertNotNull($limit->claim(self::player(4), $spelling));
        self::assertNull($limit->claim(self::player(4), 'other@example.org'));
    }

    /** The counters outlive "Remove address", so they must not say whose they are. */
    public function testTheAddressIsNotStoredWithTheCounters(): void
    {
        self::limit($this->dir)->claim(self::player(1), 'one@example.org');

        $stored = '';
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->dir, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $stored .= file_get_contents($file->getPathname());
        }
        self::assertStringContainsString('confirmation_link_address', $stored);
        self::assertStringNotContainsString('example.org', $stored);
    }

    /** A fixed day would end at once for links sent late in it, and allow three more. */
    public function testTheDailyLimitsSlide(): void
    {
        $limits = Yaml::parseFile(\dirname(__DIR__, 2) . '/config/packages/rate_limiter.yaml')['framework']['rate_limiter'];

        self::assertSame('sliding_window', $limits['confirmation_link_player']['policy']);
        self::assertSame('sliding_window', $limits['confirmation_link_address']['policy']);
    }

    /**
     * @param list<string> $answers
     *
     * @return array<string, int>
     */
    private function counted(array $answers): array
    {
        $counts = array_count_values($answers);
        ksort($counts);

        return $counts;
    }
}
