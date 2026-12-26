<?php

declare(strict_types=1);

namespace App\Subscriber;

use App\Service\MatchApiV0Chat;
use App\Service\MatchApiV0Settings;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Translates the errors of the match API for the game server plugin from
 * before it.
 *
 * That plugin shows a text to everyone in the game and keeps JSON to itself,
 * whatever it had asked for. So a match that is not saved is answered with
 * sentences: players notice it while they still know the result. A player who
 * joins is never answered with one, or everyone would read it at every join.
 *
 * It works on the finished answer, because errors come from several places: a
 * wrong token never gets as far as a controller.
 */
final readonly class MatchApiV0Subscriber
{
    public function __construct(
        private MatchApiV0Settings $settings,
        private MatchApiV0Chat $chat,
    ) {
    }

    // Before the listener that completes the headers (priority 0).
    #[AsEventListener(event: KernelEvents::RESPONSE, priority: 10)]
    public function translateError(ResponseEvent $event): void
    {
        $response = $event->getResponse();
        $query = $this->settings->queryOf($event->getRequest());
        if ($query === null || $response->getStatusCode() < Response::HTTP_BAD_REQUEST) {
            return;
        }

        if ($query === MatchApiV0Settings::QUERY_TEAM_OF_PLAYER) {
            $response->setContent('{}');
            $response->headers->set('Content-Type', 'application/json');

            return;
        }

        $reasons = $this->reasons($event->getRequest(), $response);
        $response->setContent(match (true) {
            $query !== MatchApiV0Settings::QUERY_REPORT => $this->chat->lines($reasons),
            // Another copy of this report is stored, or is being stored. Whoever reads that the
            // match was not saved would enter it a second time.
            $response->getStatusCode() === Response::HTTP_CONFLICT => $this->chat->lines(['This match was reported before. Nothing has changed.']),
            default => $this->chat->notSaved($reasons),
        });
        $response->headers->set('Content-Type', 'text/plain');
    }

    /**
     * @return list<string>
     */
    private function reasons(Request $request, Response $response): array
    {
        // The report itself was refused: it says why, field by field.
        $error = json_decode((string) $response->getContent(), true);
        $details = array_map(
            static fn(array $detail): string => sprintf('%s (%s)', $detail['message'], $detail['field'] ?? $detail['code']),
            $error['errors'] ?? [],
        );
        if ($details !== []) {
            return $details;
        }

        return [
            $this->settings->isUsedBy($request)
                ? $error['message'] ?? 'The website could not handle the request.'
                : 'The website does not take reports from this version of the plugin at this address.',
            'Please tell a league admin.',
        ];
    }
}
