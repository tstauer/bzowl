<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\OnlineNowViewData;
use App\Dto\OnlineServerPlayerViewData;
use App\Dto\OnlineServerViewData;
use App\Dto\UserViewData;
use App\Entity\ServerEntity;
use App\Repository\UserRepository;
use DateTimeImmutable;

/**
 * "Online now", each player once (design/daylight README "Players: 'Online
 * now', each player once"): who plays on each tracked server, matched to
 * accounts by callsign (docs/domain/servers.md), then the rest of the
 * players on this website.
 */
final readonly class OnlineNowService
{
    /**
     * A server that has not answered for this long shows as silent: two check
     * intervals, so one missed check does not flicker (the user, 2026-12-11).
     */
    public const int SILENT_AFTER_MINUTES = 10;

    /**
     * Up to this many people online every group is open; above it every
     * group is closed (design/daylight README "Online now: a busy evening").
     */
    public const int OPEN_UP_TO = 12;

    public function __construct(
        private UserService $userService,
        private ServerListService $serverListService,
        private UserRepository $userRepository,
        private DateTimeFormatter $dateTimeFormatter,
    ) {
    }

    public function getViewData(DateTimeImmutable $now, bool $withServers): OnlineNowViewData
    {
        $online = $this->userService->getOnlineViewData($now);
        $servers = $withServers ? $this->serverListService->getServers() : [];
        if ($servers === []) {
            return new OnlineNowViewData([], $online, null);
        }

        $onWebsite = [];
        foreach ($online as $user) {
            $onWebsite[$user->id] = true;
        }
        $accounts = $this->userRepository->findActiveByCallsigns(array_merge(
            ...array_map(static fn (ServerEntity $server): array => $server->currentCallsigns, $servers),
        ));

        $onServer = [];
        $groups = [];
        $updated = [];
        foreach ($servers as $server) {
            $lastAnswer = $server->lastPlayerUpdate;
            if ($lastAnswer === null || $this->minutesSince($lastAnswer, $now) >= self::SILENT_AFTER_MINUTES) {
                $groups[] = new OnlineServerViewData(
                    $server->name,
                    $server->host . ':' . $server->port,
                    0,
                    [],
                    true,
                    $lastAnswer,
                    $lastAnswer === null ? null : $this->dateTimeFormatter->howLong($lastAnswer, $now),
                );
                continue;
            }
            $updated[] = $this->minutesSince($lastAnswer, $now);
            $players = [];
            foreach ($server->currentCallsigns as $callsign) {
                $account = $accounts[mb_strtolower($callsign)] ?? null;
                if ($account === null) {
                    $players[] = new OnlineServerPlayerViewData($callsign, null, false);
                    continue;
                }
                $onServer[$account->id] = true;
                $players[] = new OnlineServerPlayerViewData(
                    $account->username,
                    $this->userService->getViewData($account, false),
                    isset($onWebsite[$account->id]),
                );
            }
            // League players first; a callsign without an account after them.
            usort($players, static fn (OnlineServerPlayerViewData $a, OnlineServerPlayerViewData $b): int => ($a->user === null) <=> ($b->user === null));
            $groups[] = new OnlineServerViewData($server->name, $server->host . ':' . $server->port, $server->currentPlayers, $players);
        }

        $websiteOnly = array_values(array_filter($online, static fn (UserViewData $user): bool => !isset($onServer[$user->id])));
        $people = count($websiteOnly) + array_sum(array_map(static fn (OnlineServerViewData $group): int => $group->count, $groups));

        return new OnlineNowViewData(
            $groups,
            $websiteOnly,
            $updated === [] ? null : max(0, min($updated)),
            $people > self::OPEN_UP_TO,
        );
    }

    private function minutesSince(DateTimeImmutable $moment, DateTimeImmutable $now): int
    {
        return intdiv($now->getTimestamp() - $moment->getTimestamp(), 60);
    }
}
