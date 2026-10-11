<?php

declare(strict_types=1);

namespace App\Subscriber;

use App\Exception\MatchApiException;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Every answer of the match API is a JSON object with a "status".
 *
 * A game server sees the body of an answer, but not its HTTP status code, and
 * it treats an empty body as "no answer". So an error page in HTML would look
 * like a broken connection, and the server would send the same report forever.
 */
final class MatchApiSubscriber
{
    public const string PATH_PREFIX = '/api/';

    // After Symfony logged the exception (priority 0), before it renders its error page (-128).
    #[AsEventListener(event: KernelEvents::EXCEPTION, priority: -10)]
    public function answerWithJson(ExceptionEvent $event): void
    {
        if (!$this->isApiRequest($event->getRequest())) {
            return;
        }

        $exception = $event->getThrowable();

        if ($exception instanceof MatchApiException) {
            $body = ['status' => 'error', 'code' => $exception->errorCode, 'message' => $exception->getMessage()];
            if ($exception->errors !== []) {
                $body['errors'] = $exception->errors;
            }
            $event->setResponse(new JsonResponse($body, $exception->statusCode));

            return;
        }

        $statusCode = $exception instanceof HttpExceptionInterface
            ? $exception->getStatusCode()
            : Response::HTTP_INTERNAL_SERVER_ERROR;

        // A known address called with the wrong HTTP method is "nothing here" as well:
        // the specification has one answer for that, and it must not depend on which
        // other route happens to catch the request.
        if ($statusCode === Response::HTTP_METHOD_NOT_ALLOWED) {
            $statusCode = Response::HTTP_NOT_FOUND;
        }

        // Fixed sentences only: the text of an unexpected exception may name tables or paths.
        // The codes are the ones of the specification (docs/infrastructure/match-api.md),
        // plus "bad_request" for an HTTP error no rule of the specification covers.
        [$code, $message] = match (true) {
            $statusCode === Response::HTTP_NOT_FOUND => ['not_found', 'The match API has no such address, or not for this HTTP method.'],
            $statusCode === Response::HTTP_FORBIDDEN => ['forbidden', 'This server may not do that.'],
            $statusCode >= 500 => ['server_error', 'The website could not handle the request. Try again later.'],
            default => ['bad_request', 'The website could not handle the request.'],
        };

        $event->setResponse(new JsonResponse(['status' => 'error', 'code' => $code, 'message' => $message], $statusCode));
    }

    #[AsEventListener(event: KernelEvents::RESPONSE)]
    public function forbidCaching(ResponseEvent $event): void
    {
        if ($this->isApiRequest($event->getRequest())) {
            $event->getResponse()->headers->set('Cache-Control', 'no-store');
        }
    }

    private function isApiRequest(Request $request): bool
    {
        // Decoded, the way the firewall and the router read a path: "/%61pi/" is "/api/" to them.
        return str_starts_with(rawurldecode($request->getPathInfo()), self::PATH_PREFIX);
    }
}
