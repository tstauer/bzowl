<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\MatchApi\LineupData;
use App\Dto\MatchApi\LineupTeamData;
use App\Dto\MatchApi\PlayerData;
use App\Dto\MatchApi\ReportData;
use App\Dto\MatchApi\ReportTeamData;
use App\Enum\MatchTypeEnum;
use App\Exception\MatchApiException;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use JsonException;
use Psr\Clock\ClockInterface;
use stdClass;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Reads and checks what a game server sends to the match API.
 *
 * This is the boundary of the API, the place a form type has for a web page:
 * every rule that needs nothing but the request lives here, and the services
 * behind it get typed data they can trust. Rules that need the database (is
 * there such a team? is the match too old to tell its teams about?) live in
 * those services. The rules are the ones of the specification
 * (docs/infrastructure/match-api.md).
 *
 * Fields the website does not know are ignored, so a newer game server plugin
 * can send more. That includes a version: the version of the API stands in
 * the path only.
 */
final readonly class MatchApiRequestParser
{
    /** BZFlag's four team colours. Rogues are no team, observers do not play. */
    public const array COLORS = ['red', 'green', 'blue', 'purple'];

    /** Four hours: longer than any match, short enough to catch seconds sent as milliseconds. */
    private const int MAX_DURATION_SECONDS = 14400;

    /** How far the clock of a game server may run ahead of the website's. */
    private const int CLOCK_TOLERANCE_SECONDS = 300;

    private const int MAX_PLAYERS_PER_TEAM = 100;

    // The largest score the database column holds. No league rule: no match gets near it.
    private const int MAX_SCORE = 2_147_483_647;

    private const string NOT_A_TIME = 'This value is not a time with a time zone, like 2026-10-10T18:00:03Z.';

    public function __construct(
        private ValidatorInterface $validator,
        private ClockInterface $clock,
        private MatchApiRules $rules,
    ) {
    }

    /**
     * @throws MatchApiException when the body is no JSON object, or breaks a rule
     */
    public function parseLineup(string $json): LineupData
    {
        $data = $this->decode($json);

        $errors = $this->violations($data, new Assert\Collection(
            fields: [
                'type' => $this->type(),
                'teams' => new Assert\Required([new Assert\Sequentially([
                    new Assert\NotNull(),
                    new Assert\Type('list'),
                    new Assert\Count(min: 2, max: count(self::COLORS)),
                    new Assert\All([new Assert\NotNull(), new Assert\Collection(
                        fields: [
                            'color' => $this->color(),
                            'players' => $this->players(atLeast: 1),
                        ],
                        allowExtraFields: true,
                    )]),
                    new Assert\Unique(fields: ['color'], message: 'Each team colour can be used once.'),
                ])]),
            ],
            allowExtraFields: true,
        ));

        if ($errors !== []) {
            throw MatchApiException::validationFailed($errors);
        }

        return new LineupData(
            MatchTypeEnum::from($data['type']),
            array_map(
                fn(array $team): LineupTeamData => new LineupTeamData($team['color'], $this->playerData($team['players'])),
                $data['teams'],
            ),
        );
    }

    /**
     * @throws MatchApiException when the body is no JSON object, or breaks a rule
     */
    public function parseReport(string $json): ReportData
    {
        return $this->checkReport($this->decode($json));
    }

    /**
     * For a report that did not arrive as JSON: every format is held to the same rules.
     *
     * @param array<string, mixed> $data the fields of the specification
     *
     * @throws MatchApiException when a field breaks a rule
     */
    public function checkReport(array $data): ReportData
    {
        $errors = $this->violations($data, new Assert\Collection(
            fields: [
                'id' => new Assert\Required([new Assert\Sequentially([
                    new Assert\Type('string'),
                    new Assert\NotBlank(),
                    new Assert\Uuid(),
                ])]),
                'type' => $this->type(),
                'started_at' => new Assert\Required([new Assert\Sequentially([
                    new Assert\Type('string'),
                    new Assert\NotBlank(),
                    new Assert\DateTime(
                        format: DateTimeInterface::RFC3339,
                        message: self::NOT_A_TIME,
                    ),
                    // The format check alone also takes the name of a time zone for an offset.
                    new Assert\Regex(pattern: '/(Z|[+-]\d{2}:\d{2})\z/i', message: self::NOT_A_TIME),
                ])]),
                'duration_seconds' => new Assert\Required([new Assert\Sequentially([
                    new Assert\NotNull(),
                    new Assert\Type('int'),
                    new Assert\Range(
                        min: $this->rules->minDurationSeconds,
                        max: self::MAX_DURATION_SECONDS,
                        notInRangeMessage: 'A match counts from {{ min }} seconds on, and cannot be longer than {{ max }} seconds.',
                    ),
                ])]),
                'map' => new Assert\Optional([$this->text(100)]),
                'recording' => new Assert\Optional([$this->text(255)]),
                'teams' => new Assert\Required([new Assert\Sequentially([
                    new Assert\NotNull(),
                    new Assert\Type('list'),
                    new Assert\Count(min: 2, max: count(self::COLORS)),
                    new Assert\All([new Assert\NotNull(), new Assert\Collection(
                        fields: [
                            'color' => $this->color(),
                            // Required, but it can be null: a side that is a plain colour
                            // has no league team, and the report has to say so.
                            'team_id' => new Assert\Required([new Assert\AtLeastOneOf(
                                constraints: [
                                    new Assert\IsNull(),
                                    new Assert\Sequentially([new Assert\Type('int'), new Assert\Positive()]),
                                ],
                                message: 'This value should be the id of a league team, or null for a side without one.',
                                includeInternalMessages: false,
                            )]),
                            // Never negative, like the scores a referee enters (MatchResultType).
                            'score' => new Assert\Required([new Assert\Sequentially([
                                new Assert\NotNull(),
                                new Assert\Type('int'),
                                new Assert\PositiveOrZero(),
                                new Assert\LessThanOrEqual(self::MAX_SCORE),
                            ])]),
                            'players' => $this->players(atLeast: 0),
                        ],
                        allowExtraFields: true,
                    )]),
                    new Assert\Unique(fields: ['color'], message: 'Each team colour can be used once.'),
                ])]),
            ],
            allowExtraFields: true,
        ));

        $invalid = array_column($errors, 'field');

        // The rules about the sides as a whole need sides that are sound one by one.
        if (!$this->anyStartsWith($invalid, 'teams')) {
            $teamIds = array_filter(array_column($data['teams'], 'team_id'), static fn(?int $id): bool => $id !== null);
            if (count($teamIds) !== count(array_unique($teamIds))) {
                $errors[] = MatchApiException::fieldError('teams', 'Each team can take part once.');
            } elseif ($teamIds === [] && ($data['type'] ?? null) === MatchTypeEnum::OFFICIAL->value) {
                $errors[] = MatchApiException::fieldError('teams', 'An official match needs at least one league team.');
            }
        }

        $startedAt = null;
        if (!in_array('started_at', $invalid, true) && !in_array('duration_seconds', $invalid, true)) {
            $startedAt = DateTimeImmutable::createFromFormat(DateTimeInterface::RFC3339, $data['started_at'])
                ->setTimezone(new DateTimeZone('UTC'));
            // A report describes a match that is over. A start time that puts the end
            // into the future is a wrong clock, and would move the match to the wrong
            // place in the rating history.
            $end = $startedAt->getTimestamp() + $data['duration_seconds'];
            if ($end > $this->clock->now()->getTimestamp() + self::CLOCK_TOLERANCE_SECONDS) {
                $errors[] = MatchApiException::fieldError(
                    'started_at',
                    'The match would end in the future. Check the clock of the game server.',
                );
            }
        }

        if ($errors !== []) {
            throw MatchApiException::validationFailed($errors);
        }

        return new ReportData(
            strtolower($data['id']),
            MatchTypeEnum::from($data['type']),
            $startedAt,
            $data['duration_seconds'],
            array_map(
                fn(array $team): ReportTeamData => new ReportTeamData(
                    $team['color'],
                    $team['team_id'],
                    $team['score'],
                    $this->playerData($team['players']),
                ),
                $data['teams'],
            ),
            $data['map'] ?? null,
            $data['recording'] ?? null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(string $json): array
    {
        try {
            // Read as objects first: as arrays, {} and [] look the same.
            if (!json_decode($json, false, 16, JSON_THROW_ON_ERROR) instanceof stdClass) {
                throw MatchApiException::malformedJson();
            }

            return json_decode($json, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw MatchApiException::malformedJson();
        }
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return list<array{code: string, field: string, message: string}>
     */
    private function violations(array $data, Constraint $constraint): array
    {
        $errors = [];
        foreach ($this->validator->validate($data, $constraint) as $violation) {
            $errors[] = MatchApiException::fieldError(
                $this->fieldName($violation->getPropertyPath()),
                (string) $violation->getMessage(),
            );
        }

        return $errors;
    }

    /**
     * The validator's "[teams][0][players][1][bzid]" as "teams[0].players[1].bzid".
     */
    private function fieldName(string $propertyPath): string
    {
        $name = preg_replace_callback(
            '/\[([^\]]+)\]/',
            static fn(array $match): string => ctype_digit($match[1]) ? '[' . $match[1] . ']' : '.' . $match[1],
            $propertyPath,
        );

        return ltrim((string) $name, '.');
    }

    /**
     * @param list<string> $fields
     */
    private function anyStartsWith(array $fields, string $prefix): bool
    {
        foreach ($fields as $field) {
            if (str_starts_with($field, $prefix)) {
                return true;
            }
        }

        return false;
    }

    private function type(): Constraint
    {
        return new Assert\Required([new Assert\NotNull(), new Assert\Choice(
            choices: array_map(static fn(MatchTypeEnum $type): string => $type->value, MatchTypeEnum::cases()),
        )]);
    }

    private function color(): Constraint
    {
        return new Assert\Required([new Assert\NotNull(), new Assert\Choice(choices: self::COLORS)]);
    }

    /**
     * A text that, when it is sent, says something and fits its column.
     */
    private function text(int $maxLength): Constraint
    {
        return new Assert\Sequentially([
            new Assert\Type('string'),
            new Assert\NotBlank(),
            new Assert\Length(max: $maxLength),
            // Names from the game: no emoji (docs/infrastructure/match-api.md).
            new Assert\Regex(pattern: '/^[\x{0000}-\x{FFFF}]*\z/u', message: 'This value has a character that cannot be stored.'),
        ]);
    }

    private function players(int $atLeast): Constraint
    {
        return new Assert\Required([new Assert\Sequentially([
            new Assert\NotNull(),
            new Assert\Type('list'),
            new Assert\Count(min: $atLeast, max: self::MAX_PLAYERS_PER_TEAM),
            new Assert\All([new Assert\NotNull(), new Assert\Collection(
                fields: [
                    // Text, not a number: that is how the game server and the website's
                    // login both hold a BZID.
                    'bzid' => new Assert\Required([new Assert\Sequentially([
                        new Assert\Type('string'),
                        new Assert\NotBlank(),
                        new Assert\Regex(pattern: '/^\d{1,50}\z/', message: 'A BZID has digits only.'),
                    ])]),
                    'callsign' => new Assert\Optional([new Assert\Sequentially([
                        new Assert\Type('string'),
                        new Assert\Length(max: 64),
                    ])]),
                ],
                allowExtraFields: true,
            )]),
        ])]);
    }

    /**
     * @param list<array{bzid: string, callsign?: string}> $players
     *
     * @return list<PlayerData>
     */
    private function playerData(array $players): array
    {
        return array_map(
            static fn(array $player): PlayerData => new PlayerData($player['bzid'], $player['callsign'] ?? ''),
            $players,
        );
    }
}
