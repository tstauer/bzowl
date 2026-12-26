<?php

declare(strict_types=1);

namespace App\Service;

use App\Subscriber\MatchApiSubscriber;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Request;

/**
 * Whether this league takes match reports in the format from before the match
 * API, and at which address. Wired from container parameters (config/services.yaml).
 *
 * Off by default: only a league whose game servers still have the old plugin
 * needs it.
 */
final readonly class MatchApiV0Settings
{
    // What the field "query" can say.
    public const string QUERY_REPORT = 'reportMatch';
    public const string QUERY_TEAM_OF_PLAYER = 'teamNameQuery';
    public const string QUERY_ALL_TEAMS = 'teamDump';

    /**
     * @param string $path a setting, so game servers can keep the address they
     *                     report to today when a league moves to this website
     */
    public function __construct(
        public bool $enabled = false,
        public string $path = '/api/v0/matches',
    ) {
        // Elsewhere the login of the website answers, and nobody asks for a token.
        if (!str_starts_with($path, MatchApiSubscriber::PATH_PREFIX)) {
            throw new InvalidArgumentException(sprintf('match_api.v0.path has to start with "%s", not "%s".', MatchApiSubscriber::PATH_PREFIX, $path));
        }
    }

    /**
     * Whether the request came to the address of the old format, and the league uses it.
     */
    public function isUsedBy(Request $request): bool
    {
        // Decoded, the way the firewall and the router read a path.
        return $this->enabled && rawurldecode($request->getPathInfo()) === $this->path;
    }

    /**
     * What the old plugin asks for, at whatever address of the API. Null for
     * every other request.
     */
    public function queryOf(Request $request): ?string
    {
        if (!str_starts_with(rawurldecode($request->getPathInfo()), MatchApiSubscriber::PATH_PREFIX)) {
            return null;
        }

        $query = $request->request->all()['query'] ?? null;

        return in_array($query, [self::QUERY_REPORT, self::QUERY_TEAM_OF_PLAYER, self::QUERY_ALL_TEAMS], true) ? $query : null;
    }
}
