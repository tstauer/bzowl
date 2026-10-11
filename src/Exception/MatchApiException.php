<?php

declare(strict_types=1);

namespace App\Exception;

use Psr\Log\LogLevel;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\WithLogLevel;

/**
 * A request to the match API that the website refuses.
 *
 * It carries everything the JSON answer needs: a stable code the game server
 * can act on, a sentence it can show in the game, and the single problems.
 * The codes are part of the contract (docs/infrastructure/match-api.md); the
 * wording of the messages is not.
 *
 * A refusal is no failure of the website, so it is logged as information:
 * without the level below, every rejected lineup would be an error in the log.
 */
#[WithLogLevel(LogLevel::INFO)]
final class MatchApiException extends RuntimeException
{
    /** The code of every entry that names a field of the request. */
    public const string INVALID_FIELD = 'invalid_field';

    /**
     * @param list<array<string, string>> $errors one entry per problem; each has a "code" and a "message"
     */
    private function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $statusCode,
        public readonly array $errors = [],
    ) {
        parent::__construct($message);
    }

    public static function malformedJson(): self
    {
        return new self('malformed_json', 'The request body must be a JSON object.', Response::HTTP_BAD_REQUEST);
    }

    /**
     * @param list<array{code: string, field: string, message: string}> $errors
     */
    public static function validationFailed(array $errors): self
    {
        return new self('validation_failed', 'The request is not valid.', Response::HTTP_UNPROCESSABLE_ENTITY, $errors);
    }

    /**
     * One problem with one field, in the shape every validation entry has.
     *
     * @return array{code: string, field: string, message: string}
     */
    public static function fieldError(string $field, string $message): array
    {
        return ['code' => self::INVALID_FIELD, 'field' => $field, 'message' => $message];
    }

    /**
     * @param list<array<string, string>> $errors
     */
    public static function lineupRejected(array $errors): self
    {
        return new self('lineup_rejected', 'The lineup was rejected.', Response::HTTP_UNPROCESSABLE_ENTITY, $errors);
    }

    /**
     * The id of the report is known, but what was stored under it is something else.
     */
    public static function reportConflict(): self
    {
        return new self(
            'report_conflict',
            'A report with this id was stored before, with other content. Nothing was changed.',
            Response::HTTP_CONFLICT,
        );
    }

    /**
     * Another request is storing the same report at this moment.
     */
    public static function reportInProgress(): self
    {
        return new self(
            'report_in_progress',
            'This report is being stored right now. Send it again in a moment.',
            Response::HTTP_CONFLICT,
        );
    }

    /**
     * The report was stored, and the match was deleted on the website afterwards.
     */
    public static function matchDeleted(): self
    {
        return new self(
            'match_deleted',
            'This match was reported before and has been deleted on the website. It is not stored again.',
            Response::HTTP_GONE,
        );
    }
}
