<?php

declare(strict_types=1);

namespace App\Subscriber;

use App\Dto\MatchApi\ReportTeamData;
use App\Entity\MatchResultEntity;
use App\Entity\MessageEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Enum\MatchTypeEnum;
use App\Event\MatchReportedEvent;
use App\Event\MatchReportRejectedEvent;
use App\Repository\TeamRepository;
use App\Service\MatchApiRules;
use App\Service\MessageService;
use App\Service\SiteUrlGenerator;
use DateTimeImmutable;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Tells the teams of a match when a game server reported it long after it was
 * played. Nobody enters these matches by hand, so nobody would notice.
 */
final readonly class MatchReportNotificationSubscriber
{
    public function __construct(
        private MessageService $messageService,
        private TeamRepository $teamRepository,
        private MatchApiRules $rules,
        private SiteUrlGenerator $siteUrls,
    ) {
    }

    /**
     * A late match is stored and rated. The teams know whether it was played
     * like that, so they are the ones to check it.
     */
    #[AsEventListener]
    public function onMatchReported(MatchReportedEvent $event): void
    {
        $match = $event->match;
        $endedAt = $match->timestamp->add($match->duration);
        if (!$this->rules->isLate($endedAt, $event->receipt->receivedAt)) {
            return;
        }

        $results = $match->results->toArray();
        $sides = implode(', ', array_map(
            static fn(MatchResultEntity $result): string => sprintf('%s %d', $result->sideName(), $result->score),
            $results,
        ));

        $this->tell(
            array_map(static fn(MatchResultEntity $result): ?TeamEntity => $result->team, $results),
            $match->createdBy,
            sprintf('Match reported late: %s', $sides),
            [
                $this->whatWasReported((string) $event->receipt->server?->name, $endedAt, $event->receipt->receivedAt),
                $this->theMatch($sides, $match->type, $match->timestamp),
                'A report normally arrives right after the match. Please check the result. If the match was not played like this, tell a league admin.',
                // From DEFAULT_URI: the report's request carries a Host header a client chose.
                $this->siteUrls->generate('app_match_show', ['id' => $match->id]),
            ],
        );
    }

    /**
     * A refused match leaves no trace on the website. The players played it,
     * so they must not find out by its absence.
     */
    #[AsEventListener]
    public function onMatchReportRejected(MatchReportRejectedEvent $event): void
    {
        $report = $event->report;
        $endedAt = $report->startedAt->modify(sprintf('+%d seconds', $report->durationSeconds));
        $sides = implode(', ', array_map(
            // Every team exists by now; a side without one is named like MatchResultEntity::sideName().
            static fn(ReportTeamData $side): string => sprintf(
                '%s %d',
                $side->teamId === null ? mb_ucfirst($side->color) : ($event->teams[$side->teamId] ?? null)?->name,
                $side->score,
            ),
            $report->teams,
        ));

        $this->tell(
            array_values($event->teams),
            $event->reportedBy,
            sprintf('Match not stored: %s', $sides),
            [
                $this->whatWasReported((string) $event->server->name, $endedAt, $event->receivedAt),
                $this->theMatch($sides, $report->type, $report->startedAt),
                sprintf(
                    'A report older than %s points to a fault, so the match was not stored. If it was played like this, ask a referee to enter it.',
                    $this->rules->maxReportAgeInWords(),
                ),
            ],
        );
    }

    /**
     * One message for all teams, so a reply reaches everyone who played.
     *
     * @param list<TeamEntity|null> $teams
     * @param list<string>          $paragraphs
     */
    private function tell(array $teams, UserEntity $sender, string $subject, array $paragraphs): void
    {
        $ids = [];
        foreach ($teams as $team) {
            if ($team?->id !== null) {
                $ids[] = $team->id;
            }
        }

        // The rule of the message form, not a second one: what a person
        // cannot write to, the website does not write to either.
        $recipients = $this->teamRepository->findRecipientsByIds($ids);
        if ($recipients === []) {
            return;
        }

        $message = new MessageEntity();
        $message->subject = $subject;
        $message->content = implode("\n\n", $paragraphs);
        foreach ($recipients as $team) {
            $message->addressedTeams->add($team);
        }

        $this->messageService->createMessage($sender, $message);
    }

    private function whatWasReported(string $serverName, DateTimeImmutable $endedAt, DateTimeImmutable $receivedAt): string
    {
        $hours = intdiv($receivedAt->getTimestamp() - $endedAt->getTimestamp(), 3600);
        // Hours below two days: "1 days" would be off by up to a day.
        $days = $hours < 48 ? 0 : intdiv($hours, 24);
        $hours -= $days * 24;

        // Never rounded down to whole days: "7 days" for a report refused as
        // older than 7 days would contradict the sentence that follows it.
        $age = implode(' and ', array_filter([
            $days > 0 ? sprintf('%d days', $days) : null,
            $hours > 0 ? sprintf($hours === 1 ? '%d hour' : '%d hours', $hours) : null,
        ]));

        return sprintf('The game server "%s" reported this match %s after it ended:', $serverName, $age);
    }

    private function theMatch(string $sides, MatchTypeEnum $type, DateTimeImmutable $startedAt): string
    {
        // UTC, and said so: the text is stored once and read in many time zones.
        return sprintf('%s (%s match, played on %s UTC)', $sides, $type->value, $startedAt->format('Y-m-d H:i'));
    }
}
