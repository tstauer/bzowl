<?php

declare(strict_types=1);

namespace App\Tests\Exception;

use App\Exception\MatchApiException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\ErrorHandler\BufferingLogger;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\EventListener\ErrorListener;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class MatchApiExceptionTest extends TestCase
{
    #[DataProvider('provideRefusals')]
    public function testRefusalIsNotLoggedAsAFailureOfTheWebsite(MatchApiException $refusal): void
    {
        // A rejected lineup is a normal evening. Logged as an error, the refusals
        // would bury the real failures in the error log.
        $logger = new BufferingLogger();
        new ErrorListener('unused', $logger)->logKernelException(new ExceptionEvent(
            $this->createStub(HttpKernelInterface::class),
            Request::create('/api/v1/matches', 'POST'),
            HttpKernelInterface::MAIN_REQUEST,
            $refusal,
        ));

        self::assertSame(['info'], array_column($logger->cleanLogs(), 0));
    }

    public static function provideRefusals(): iterable
    {
        yield 'malformed_json' => [MatchApiException::malformedJson()];
        yield 'validation_failed' => [MatchApiException::validationFailed([])];
        yield 'lineup_rejected' => [MatchApiException::lineupRejected([])];
        yield 'report_conflict' => [MatchApiException::reportConflict()];
        yield 'report_in_progress' => [MatchApiException::reportInProgress()];
        yield 'match_deleted' => [MatchApiException::matchDeleted()];
    }
}
