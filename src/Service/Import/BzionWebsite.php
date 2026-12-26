<?php

declare(strict_types=1);

namespace App\Service\Import;

use App\Entity\NewsEntity;
use App\Entity\UserEntity;
use App\Enum\UserStatusEnum;
use App\Service\HomePageService;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Intl\Countries;

/** Every time in the database of this website is in UTC. */
final readonly class BzionWebsite implements OldWebsite
{
    private const string SUPPORTED_VERSION = '20180114092648';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    public function columns(): array
    {
        return [
            'players' => ['id', 'bzid', 'username', 'status', 'outdated', 'description', 'country', 'timezone', 'joined', 'last_login', 'admin_notes'],
            'countries' => ['id', 'iso'],
            'news' => ['id', 'subject', 'content', 'created', 'author', 'status'],
        ];
    }

    public function values(): array
    {
        return [
            'players' => ['status' => ['active', 'disabled', 'deleted', 'reported', 'banned', 'test']],
            'news' => ['status' => ['published', 'revision', 'draft', 'disabled', 'deleted']],
        ];
    }

    public function version(OldDatabase $old): string
    {
        $latest = $old->hasColumn('migration_log', 'version') ? $old->pairs('SELECT 1, MAX(version) FROM migration_log')[1] : null;

        return sprintf('Its last migration is %s; this command was made for %s (release 0.10.1).', $latest ?? 'unknown', self::SUPPORTED_VERSION);
    }

    public function import(OldDatabase $old, ImportReport $report): void
    {
        $this->importPlayers($old, $report);
        $this->importNews($old, $report);
    }

    private function importPlayers(OldDatabase $old, ImportReport $report): void
    {
        $report->at('Players');
        $names = new UniqueNames(UserEntity::USERNAME_MAX_LENGTH);
        $taken = 0;
        // Who keeps a name that two have: the one the forum still knows by it, then whoever was here last.
        $rows = $old->rows('SELECT p.*, c.iso FROM players p LEFT JOIN countries c ON c.id = p.country ORDER BY p.outdated, p.last_login DESC, p.id');
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $report->at('Players', $id);
            $forumNumber = trim((string) $row['bzid']);
            // Without a forum number nobody can log in, so the name stays free for whoever can.
            $name = $names->take($row['username'], $id, $forumNumber !== '');
            if ($name !== $row['username']) {
                $report->note('Players with another name', $row['username'] . ' → ' . $name);
            }

            $player = new UserEntity();
            $player->id = $id;
            $player->bzbbId = $forumNumber === '' ? null : $forumNumber;
            $player->username = $name;
            $player->status = match ($row['status']) {
                'disabled', 'test' => UserStatusEnum::LOGIN_DISABLED,
                'deleted' => UserStatusEnum::DELETED,
                default => UserStatusEnum::ACTIVE,
            };
            if ($row['status'] === 'banned') {
                // The old website no longer used this mark: what counts is in its list of bans.
                $report->note('Players marked "banned", taken over as active; only a public ban counts', $name);
            }
            $player->createdAt = OldDatabase::time($row['joined']) ?? $this->clock->now();
            $player->lastLoginAt = OldDatabase::time($row['last_login']);
            $player->country = Countries::exists((string) $row['iso']) ? $row['iso'] : null;
            $player->timezone = in_array($row['timezone'], DateTimeZone::listIdentifiers(), true) ? $row['timezone'] : null;
            $player->adminComments = (string) $row['admin_notes'];
            if ($player->status === UserStatusEnum::ACTIVE) {
                $player->description = (string) $row['description'];
            }
            $this->entityManager->persist($player);
            ++$taken;
        }
        $this->write();
        $report->count('Players', $taken, $taken);
    }

    private function importNews(OldDatabase $old, ImportReport $report): void
    {
        $report->at('News');
        $taken = 0;
        foreach ($old->rows("SELECT n.*, p.id AS known_author FROM news n LEFT JOIN players p ON p.id = n.author WHERE n.status IN ('published', 'revision')") as $row) {
            $report->at('News', (int) $row['id']);
            if ($row['status'] === 'revision') {
                $report->note('News and pages that were not listed, only reachable by link', $row['subject']);
            }

            $entry = new NewsEntity();
            $entry->id = (int) $row['id'];
            $entry->title = $row['subject'];
            $entry->rawContent = $row['content'];
            $entry->page = HomePageService::NEWS_PAGE;
            $entry->author = $row['known_author'] === null ? null : $this->entityManager->getReference(UserEntity::class, (int) $row['known_author']);
            $entry->createdAt = OldDatabase::time($row['created']) ?? $this->clock->now();
            $this->entityManager->persist($entry);
            ++$taken;
        }
        $this->write();
        $report->count('News', $old->count('news'), $taken);
    }

    /** Each part goes to the database at its end, so the next one starts with an empty memory. */
    private function write(): void
    {
        $this->entityManager->flush();
        $this->entityManager->clear();
    }
}
