<?php

declare(strict_types=1);

namespace App\Tests\Subscriber;

use App\Subscriber\MatchApiSubscriber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Throwable;

/**
 * The cases of an answer below /api/ that the routes of today cannot produce.
 * The usual ones are tested through the endpoints, in tests/Application.
 */
final class MatchApiSubscriberTest extends TestCase
{
    public function testWrongMethodIsAnAddressTheApiDoesNotHave(): void
    {
        // The specification knows one answer for "nothing here": not_found.
        $response = $this->answerTo('/api/v1/matches', new MethodNotAllowedHttpException(['POST']));

        self::assertSame(404, $response?->getStatusCode());
        self::assertSame('not_found', $this->body($response)['code']);
    }

    #[DataProvider('provideSpellingsOfAnApiPath')]
    public function testPathIsRecognisedHoweverItIsSpelled(string $path): void
    {
        // The firewall and the router read the decoded path. An answer in HTML
        // for a path they both take for the API would look like a broken connection.
        $response = $this->answerTo($path, new RuntimeException('Something broke.'));

        self::assertSame(500, $response?->getStatusCode());
        self::assertSame('server_error', $this->body($response)['code']);
        self::assertStringContainsString('no-store', (string) $this->cacheControlFor($path));
    }

    public static function provideSpellingsOfAnApiPath(): iterable
    {
        yield 'plain' => ['/api/v1/matches'];
        yield 'a letter percent-encoded' => ['/%61pi/v1/matches'];
        yield 'a slash percent-encoded stays part of a name' => ['/api/v1%2Fmatches'];
    }

    public function testPagesOutsideTheApiAreLeftAlone(): void
    {
        self::assertNull($this->answerTo('/apiary', new NotFoundHttpException()));
        self::assertNull($this->cacheControlFor('/teams'));
    }

    private function answerTo(string $path, Throwable $exception): ?Response
    {
        $event = new ExceptionEvent(
            $this->createStub(HttpKernelInterface::class),
            Request::create($path, 'POST'),
            HttpKernelInterface::MAIN_REQUEST,
            $exception,
        );
        new MatchApiSubscriber(new TokenStorage(), new NullLogger())->answerWithJson($event);

        return $event->getResponse();
    }

    private function cacheControlFor(string $path): ?string
    {
        $response = new Response();
        $response->headers->remove('Cache-Control');
        new MatchApiSubscriber(new TokenStorage(), new NullLogger())->forbidCaching(new ResponseEvent(
            $this->createStub(HttpKernelInterface::class),
            Request::create($path, 'POST'),
            HttpKernelInterface::MAIN_REQUEST,
            $response,
        ));

        return $response->headers->has('Cache-Control') ? $response->headers->get('Cache-Control') : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function body(?Response $response): array
    {
        return json_decode((string) $response?->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }
}
