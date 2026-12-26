<?php

declare(strict_types=1);

namespace App\Service\Import;

use App\Entity\NewsEntity;
use App\Entity\PathEntity;
use App\Entity\ServerEntity;
use App\Entity\StaticPagesEntity;
use App\Entity\StaticPageVersionEntity;
use App\Entity\TeamEntity;
use App\Entity\UserBanEntity;
use App\Entity\UserEntity;
use App\Enum\FixedPageEnum;
use App\Enum\UserStatusEnum;
use App\Exception\ImportStoppedException;
use App\Form\Type\TeamNameType;
use App\Service\DroppedPictureFinder;
use App\Service\HomePageService;
use App\Service\NameFolding;
use App\Service\StaticPageAddressChecker;
use App\Service\StaticPageRenderer;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Intl\Countries;
use Symfony\Component\String\Slugger\SluggerInterface;

/** Every time in the database of this website is in UTC. */
final readonly class BzionWebsite implements OldWebsite
{
    private const string SUPPORTED_VERSION = '20180114092648';

    private const string ONLY_BY_LINK = 'News and pages that were not listed, only reachable by link';
    private const int DESCRIPTION_MAX_LENGTH = 5000;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        private FormFactoryInterface $formFactory,
        private StaticPageRenderer $pageRenderer,
        private StaticPageAddressChecker $addressChecker,
        private DroppedPictureFinder $pictureFinder,
        private SluggerInterface $slugger,
        private BzionMatches $matches,
        private BzionMessages $messages,
    ) {
    }

    public function columns(): array
    {
        return [
            'players' => ['id', 'bzid', 'team', 'username', 'status', 'outdated', 'description', 'country', 'timezone', 'joined', 'last_login', 'admin_notes'],
            'countries' => ['id', 'iso'],
            'teams' => ['id', 'name', 'description', 'created', 'leader', 'status'],
            'bans' => ['id', 'player', 'expiration', 'reason', 'created', 'author', 'is_soft_ban', 'status'],
            'servers' => ['id', 'name', 'domain', 'port', 'owner', 'status'],
            'news' => ['id', 'subject', 'content', 'created', 'author', 'status'],
            'pages' => ['id', 'name', 'alias', 'content', 'updated', 'author', 'home', 'status'],
            'matches' => [
                'id', 'team_a', 'team_b', 'team_a_points', 'team_b_points', 'timestamp', 'updated', 'duration',
                'entered_by', 'status', 'team_a_color', 'team_b_color', 'match_type',
            ],
            'conversations' => ['id', 'subject', 'status'],
            'messages' => ['id', 'conversation_to', 'player_from', 'timestamp', 'message', 'status', 'event_type'],
            'player_conversations' => ['player', 'conversation', 'read'],
            'match_participation' => ['match_id', 'user_id', 'team_loyalty'],
        ];
    }

    public function values(): array
    {
        return [
            'players' => ['status' => ['active', 'disabled', 'deleted', 'reported', 'banned', 'test']],
            'teams' => ['status' => ['open', 'closed', 'disabled', 'deleted']],
            'bans' => ['status' => ['public', 'hidden', 'deleted']],
            'servers' => ['status' => ['active', 'disabled', 'deleted']],
            'pages' => ['status' => ['live', 'revision', 'disabled', 'deleted']],
            'matches' => [
                'status' => ['entered', 'disabled', 'deleted', 'reported'],
                'match_type' => ['official', 'fm', 'special'],
                'team_a_color' => ['', 'red', 'green', 'blue', 'purple'],
                'team_b_color' => ['', 'red', 'green', 'blue', 'purple'],
            ],
            'conversations' => ['status' => ['active', 'disabled', 'deleted', 'reported']],
            'messages' => ['status' => ['visible', 'hidden', 'deleted', 'reported']],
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
        $this->importTeams($old, $report);
        $this->importBans($old, $report);
        $this->importServers($old, $report);
        $this->importNews($old, $report);
        $this->importPages($old, $report);
        $this->messages->import($old, $report);
        $this->matches->import($old, $report);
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

    /** After the players: a team names its captain, and only then the members can name their team. */
    private function importTeams(OldDatabase $old, ImportReport $report): void
    {
        $report->at('Teams');
        /** @var array<int, list<int>> $members */
        $members = [];
        foreach ($old->rows("SELECT id, team FROM players WHERE team IS NOT NULL AND status <> 'deleted' ORDER BY id") as $row) {
            $members[(int) $row['team']][] = (int) $row['id'];
        }
        /** @var array<int, string> $firstMatch */
        $firstMatch = [];
        foreach (['team_a', 'team_b'] as $side) {
            foreach ($old->pairs(sprintf("SELECT %1\$s, MIN(timestamp) FROM matches WHERE %1\$s IS NOT NULL AND status IN ('entered', 'reported') GROUP BY %1\$s", $side)) as $id => $time) {
                $firstMatch[$id] = min($firstMatch[$id] ?? $time, $time);
            }
        }

        $names = new UniqueNames(TeamEntity::NAME_MAX_LENGTH);
        $taken = 0;
        foreach ($old->rows("SELECT * FROM teams ORDER BY CASE status WHEN 'deleted' THEN 2 WHEN 'disabled' THEN 1 ELSE 0 END, id") as $row) {
            $id = (int) $row['id'];
            $report->at('Teams', $id);
            $isGone = in_array($row['status'], ['disabled', 'deleted'], true);
            if ($row['status'] === 'deleted' && !isset($firstMatch[$id])) {
                // As on this website: without a match, nothing depends on it.
                continue;
            }
            $name = $names->take($row['name'], $id);
            if ($name !== $row['name']) {
                $report->note('Teams with another name', $row['name'] . ' → ' . $name);
            }
            if (!$this->formTakes($name)) {
                $report->note('Teams with a name the team form refuses', $name);
            }

            $team = new TeamEntity();
            $team->id = $id;
            $team->name = $name;
            $team->created = OldDatabase::time($row['created']) ?? OldDatabase::time($firstMatch[$id] ?? null) ?? $this->clock->now();
            $team->isPubliclyJoinable = $row['status'] === 'open';
            $team->rawDescription = $row['status'] === 'deleted' ? '' : mb_substr((string) $row['description'], 0, self::DESCRIPTION_MAX_LENGTH);
            if ($row['status'] !== 'deleted' && mb_strlen((string) $row['description']) > self::DESCRIPTION_MAX_LENGTH) {
                $report->note(sprintf('Team descriptions cut to %d characters', self::DESCRIPTION_MAX_LENGTH), $name);
            }

            if (!$isGone && !isset($members[$id])) {
                $report->note('Teams without members, deactivated', $name);
                $isGone = true;
            }
            $team->isDeactivated = $isGone;
            if ($isGone) {
                unset($members[$id]);
            } elseif (in_array((int) $row['leader'], $members[$id], true)) {
                $team->owner = $this->player((int) $row['leader']);
            } else {
                $report->note('Teams without a captain: an admin has to choose one', $name);
            }
            $this->entityManager->persist($team);
            ++$taken;
        }
        $this->write();

        $join = $this->entityManager->createQuery(sprintf('UPDATE %s p SET p.team = :team WHERE p.id IN (:players)', UserEntity::class));
        foreach (array_intersect_key($members, array_flip($this->takenTeams())) as $team => $players) {
            $join->execute(['team' => $team, 'players' => $players]);
        }
        $report->count('Teams', $old->count('teams'), $taken);
    }

    /** @return list<int> */
    private function takenTeams(): array
    {
        return $this->entityManager->createQuery(sprintf('SELECT t.id FROM %s t', TeamEntity::class))->getSingleColumnResult();
    }

    private function formTakes(string $teamName): bool
    {
        return $this->formFactory->create(TeamNameType::class)->submit($teamName)->isValid();
    }

    private function importBans(OldDatabase $old, ImportReport $report): void
    {
        $report->at('Bans');
        $now = $this->clock->now();
        /** @var array<int, true> $running players who have their one running ban */
        $running = [];
        $taken = 0;
        // Without an end first, then the latest end: of several running bans the longest counts.
        $rows = $old->rows("SELECT b.*, p.username FROM bans b JOIN players p ON p.id = b.player WHERE b.status <> 'deleted' ORDER BY b.expiration IS NOT NULL, b.expiration DESC, b.id");
        foreach ($rows as $row) {
            $report->at('Bans', (int) $row['id']);
            $endsAt = OldDatabase::time($row['expiration']);
            $isRunning = $endsAt === null || $endsAt > $now;
            if ($row['status'] === 'hidden' || (int) $row['is_soft_ban'] === 1) {
                if ($isRunning) {
                    $report->note('Bans that are not public and still running, left out', $row['username']);
                }
                continue;
            }
            $player = (int) $row['player'];
            if ($isRunning && isset($running[$player])) {
                $report->note('Bans beside a longer one of the same player, left out', $row['username']);
                continue;
            }
            if ($isRunning) {
                $running[$player] = true;
            }

            $this->entityManager->persist(new UserBanEntity(
                $this->player($player),
                $row['reason'],
                $this->player((int) $row['author']),
                OldDatabase::time($row['created']),
                $endsAt,
            ));
            ++$taken;
        }
        $this->write();
        $report->count('Bans', $old->count('bans'), $taken);
    }

    private function importServers(OldDatabase $old, ImportReport $report): void
    {
        $report->at('Servers');
        $seen = [];
        $taken = 0;
        foreach ($old->rows("SELECT s.*, p.username FROM servers s LEFT JOIN players p ON p.id = s.owner WHERE s.status = 'active' ORDER BY s.id") as $row) {
            $report->at('Servers', (int) $row['id']);
            $name = 'name ' . NameFolding::fold($row['name']);
            $address = 'address ' . strtolower($row['domain']) . ':' . $row['port'];
            if (isset($seen[$name]) || isset($seen[$address])) {
                $report->note('Servers with the name or the address of another one, left out', $row['name']);
                continue;
            }
            $seen[$name] = $seen[$address] = true;

            $server = new ServerEntity();
            $server->name = $row['name'];
            $server->host = $row['domain'];
            $server->port = (int) $row['port'];
            $server->owner = (string) $row['username'];
            // Not asked yet.
            $server->lastPlayerUpdate = null;
            $this->entityManager->persist($server);
            ++$taken;
        }
        $this->write();
        $report->count('Servers', $old->count('servers'), $taken);
    }

    /** The old pages are Markdown, like ours, so they get a first version and can be edited at once. */
    private function importPages(OldDatabase $old, ImportReport $report): void
    {
        $report->at('Pages');
        $taken = [];
        foreach ($old->rows("SELECT * FROM pages WHERE status IN ('live', 'revision') ORDER BY id") as $row) {
            $report->at('Pages', (int) $row['id']);
            $title = $row['name'];
            if ((int) $row['home'] === 1) {
                $report->note('The old front page, left out: write the welcome text on the home page', $title);
                continue;
            }
            $name = (string) $row['alias'] !== '' ? $row['alias'] : $this->slugger->slug($title)->toString();
            $fixed = FixedPageEnum::tryFromAddress('/' . $name . '/');
            $address = $fixed->value ?? '/' . $name . '/';
            if (isset($taken[mb_strtolower($address)]) || ($fixed === null && $this->addressChecker->isTaken($name))) {
                throw new ImportStoppedException(sprintf('The page "%s" has the address %s, which this website needs. Give it another one on the old website.', $title, $address));
            }
            $taken[mb_strtolower($address)] = true;
            if ($row['status'] === 'revision') {
                $report->note(self::ONLY_BY_LINK, $title);
            }
            if ($this->pictureFinder->find($row['content']) !== []) {
                $report->note('Pages that lose their pictures', $title);
            }

            $content = $this->pageRenderer->render($row['content']);
            $markdown = $content === '' ? '' : $row['content'];
            $changed = OldDatabase::time($row['updated']) ?? $this->clock->now();
            if ($title !== $fixed?->title()) {
                $this->entityManager->persist((new PathEntity())->setRequestPath($address)->setTitle($title));
            }
            $page = new StaticPagesEntity();
            $page->setPage($address);
            $page->setRawContent($markdown);
            $page->setContent($content);
            $page->setAuthor((int) $row['author']);
            $page->setLastModified($changed);
            $this->entityManager->persist($page);
            $this->entityManager->persist(new StaticPageVersionEntity($address, 1, $markdown, $content, $this->player((int) $row['author']), $changed));
        }
        $this->write();
        $report->count('Pages', $old->count('pages'), count($taken));
    }

    private function player(int $id): UserEntity
    {
        return $this->entityManager->getReference(UserEntity::class, $id);
    }

    private function importNews(OldDatabase $old, ImportReport $report): void
    {
        $report->at('News');
        $taken = 0;
        foreach ($old->rows("SELECT n.*, p.id AS known_author FROM news n LEFT JOIN players p ON p.id = n.author WHERE n.status IN ('published', 'revision')") as $row) {
            $report->at('News', (int) $row['id']);
            if ($row['status'] === 'revision') {
                $report->note(self::ONLY_BY_LINK, $row['subject']);
            }

            $entry = new NewsEntity();
            $entry->id = (int) $row['id'];
            $entry->title = $row['subject'];
            $entry->rawContent = $row['content'];
            $entry->page = HomePageService::NEWS_PAGE;
            $entry->author = $row['known_author'] === null ? null : $this->player((int) $row['known_author']);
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
