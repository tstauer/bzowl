<?php

declare(strict_types=1);

namespace App\Service\Import;

use App\Entity\MapAliasEntity;
use App\Entity\NewsEntity;
use App\Entity\PathEntity;
use App\Entity\StaticPagesEntity;
use App\Entity\StaticPageVersionEntity;
use App\Entity\TeamEntity;
use App\Entity\UserBanEntity;
use App\Entity\UserEntity;
use App\Enum\FixedPageEnum;
use App\Enum\UserStatusEnum;
use App\Service\DroppedPictureFinder;
use App\Service\HomePageService;
use App\Service\MapName;
use App\Service\NameFolding;
use App\Service\StaticPageAddressChecker;
use App\Service\StaticPageRenderer;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Intl\Countries;
use Symfony\Component\String\Slugger\SluggerInterface;

/** Every time in the database of this website is in UTC. */
final readonly class BzionWebsite implements OldWebsite
{
    private const string SUPPORTED_VERSION = '20180114092648';

    private const string ONLY_BY_LINK = 'News and pages that were not listed, only reachable by link';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        private PlayerImport $playerImport,
        private TeamImport $teamImport,
        private ServerImport $serverImport,
        private StaticPageRenderer $pageRenderer,
        private StaticPageAddressChecker $addressChecker,
        private DroppedPictureFinder $pictureFinder,
        private SluggerInterface $slugger,
        private BzionMatches $matches,
        private BzionMessages $messages,
    ) {
    }

    public function columns(OldDatabase $old): array
    {
        return [
            'players' => ['id', 'bzid', 'team', 'username', 'status', 'outdated', 'description', 'country', 'timezone', 'joined', 'last_login', 'admin_notes', 'avatar'],
            'countries' => ['id', 'iso'],
            'teams' => ['id', 'name', 'description', 'created', 'leader', 'status', 'avatar'],
            'bans' => ['id', 'player', 'expiration', 'reason', 'created', 'author', 'is_soft_ban', 'status'],
            'servers' => ['id', 'name', 'domain', 'port', 'owner', 'status'],
            'news' => ['id', 'subject', 'content', 'created', 'author', 'status'],
            'pages' => ['id', 'name', 'alias', 'content', 'updated', 'author', 'home', 'status'],
            'matches' => [
                'id', 'team_a', 'team_b', 'team_a_points', 'team_b_points', 'timestamp', 'updated', 'duration',
                'entered_by', 'status', 'team_a_color', 'team_b_color', 'match_type', 'map',
            ],
            'maps' => ['id', 'name', 'alias'],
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
        $this->importMapAliases($old, $report);
        $this->matches->import($old, $report);
    }

    /** Not those of accounts nobody can log in with: their descriptions stay out, too. */
    public function pictures(OldDatabase $old): array
    {
        $pictures = [];
        foreach ($old->rows("SELECT id, username, avatar FROM players WHERE avatar <> '' AND status IN ('active', 'reported', 'banned') ORDER BY id") as $row) {
            $pictures[] = new OldPicture(UserEntity::class, (int) $row['id'], $row['username'], $row['avatar']);
        }
        foreach ($old->rows("SELECT id, name, avatar FROM teams WHERE avatar <> '' AND status <> 'deleted' ORDER BY id") as $row) {
            $pictures[] = new OldPicture(TeamEntity::class, (int) $row['id'], $row['name'], $row['avatar']);
        }

        return $pictures;
    }

    private function importPlayers(OldDatabase $old, ImportReport $report): void
    {
        $report->at('Players');
        $taken = $this->playerImport->import($this->players($old, $report), $report);
        $report->count('Players', $old->count('players'), $taken);
    }

    /** @return iterable<OldPlayer> */
    private function players(OldDatabase $old, ImportReport $report): iterable
    {
        // Who keeps a name that two have: the one the forum still knows by it, then whoever was here last.
        $rows = $old->rows('SELECT p.*, c.iso FROM players p LEFT JOIN countries c ON c.id = p.country ORDER BY p.outdated, p.last_login DESC, p.id');
        foreach ($rows as $row) {
            $report->at('Players', (int) $row['id']);
            if ($row['status'] === 'banned') {
                // The old website no longer used this mark: what counts is in its list of bans.
                $report->note('Players marked "banned", taken over as active; only a public ban counts', $row['username']);
            }

            yield new OldPlayer(
                (int) $row['id'],
                $row['username'],
                trim((string) $row['bzid']),
                match ($row['status']) {
                    'disabled', 'test' => UserStatusEnum::LOGIN_DISABLED,
                    'deleted' => UserStatusEnum::DELETED,
                    default => UserStatusEnum::ACTIVE,
                },
                OldDatabase::time($row['joined']),
                OldDatabase::time($row['last_login']),
                Countries::exists((string) $row['iso']) ? $row['iso'] : null,
                in_array($row['timezone'], DateTimeZone::listIdentifiers(), true) ? $row['timezone'] : null,
                (string) $row['description'],
                (string) $row['admin_notes'],
            );
        }
    }

    private function importTeams(OldDatabase $old, ImportReport $report): void
    {
        $report->at('Teams');
        /** @var array<int, list<int>> $members */
        $members = [];
        foreach ($old->rows("SELECT id, team FROM players WHERE team IS NOT NULL AND status <> 'deleted' ORDER BY id") as $row) {
            $members[(int) $row['team']][] = (int) $row['id'];
        }

        $report->count('Teams', $old->count('teams'), $this->teamImport->import($this->teams($old, $report), $members, $report));
    }

    /** @return iterable<OldTeam> */
    private function teams(OldDatabase $old, ImportReport $report): iterable
    {
        /** @var array<int, string> $firstMatch */
        $firstMatch = [];
        foreach (['team_a', 'team_b'] as $side) {
            foreach ($old->pairs(sprintf("SELECT %1\$s, MIN(timestamp) FROM matches WHERE %1\$s IS NOT NULL AND status IN ('entered', 'reported') GROUP BY %1\$s", $side)) as $id => $time) {
                $firstMatch[$id] = min($firstMatch[$id] ?? $time, $time);
            }
        }

        foreach ($old->rows("SELECT * FROM teams ORDER BY CASE status WHEN 'deleted' THEN 2 WHEN 'disabled' THEN 1 ELSE 0 END, id") as $row) {
            $id = (int) $row['id'];
            $report->at('Teams', $id);
            if ($row['status'] === 'deleted' && !isset($firstMatch[$id])) {
                // As on this website: without a match, nothing depends on it.
                continue;
            }

            yield new OldTeam(
                $id,
                $row['name'],
                OldDatabase::time($row['created']) ?? OldDatabase::time($firstMatch[$id] ?? null),
                in_array($row['status'], ['disabled', 'deleted'], true),
                $row['status'] === 'open',
                (int) $row['leader'],
                $row['status'] === 'deleted' ? '' : (string) $row['description'],
            );
        }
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
        $report->count('Servers', $old->count('servers'), $this->serverImport->import($this->servers($old, $report), $report));
    }

    /** @return iterable<OldServer> */
    private function servers(OldDatabase $old, ImportReport $report): iterable
    {
        foreach ($old->rows("SELECT s.*, p.username FROM servers s LEFT JOIN players p ON p.id = s.owner WHERE s.status = 'active' ORDER BY s.id") as $row) {
            $report->at('Servers', (int) $row['id']);
            yield new OldServer((int) $row['id'], $row['name'], $row['domain'], (int) $row['port'], (string) $row['username']);
        }
    }

    /** The old pages are Markdown, like ours, so they get a first version and can be edited at once. */
    private function importPages(OldDatabase $old, ImportReport $report): void
    {
        $report->at('Pages');
        $addresses = new PageAddresses($this->addressChecker);
        $taken = 0;
        foreach ($old->rows("SELECT * FROM pages WHERE status IN ('live', 'revision') ORDER BY id") as $row) {
            $report->at('Pages', (int) $row['id']);
            $title = $row['name'];
            if ((int) $row['home'] === 1) {
                $report->note('The old front page, left out: write the welcome text on the home page', $title);
                continue;
            }
            $name = (string) $row['alias'] !== '' ? $row['alias'] : $this->slugger->slug($title)->toString();
            $address = $addresses->take($name, $title);
            if ($row['status'] === 'revision') {
                $report->note(self::ONLY_BY_LINK, $title);
            }
            if ($this->pictureFinder->find($row['content']) !== []) {
                $report->note('Pages that lose their pictures', $title);
            }

            $content = $this->pageRenderer->render($row['content']);
            $markdown = $content === '' ? '' : $row['content'];
            $changed = OldDatabase::time($row['updated']) ?? $this->clock->now();
            if ($title !== FixedPageEnum::tryFromAddress($address)?->title()) {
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
            ++$taken;
        }
        $this->write();
        $report->count('Pages', $old->count('pages'), $taken);
    }

    private function player(int $id): UserEntity
    {
        return $this->entityManager->getReference(UserEntity::class, $id);
    }

    /**
     * The alias is the name of the map on the game servers, which they report.
     * The matches have the name instead, so without a rule each map played
     * before and after the import would be two.
     */
    private function importMapAliases(OldDatabase $old, ImportReport $report): void
    {
        $report->at('Maps');
        /** @var array<string, string> $maps folded name => name */
        $maps = [];
        $rows = iterator_to_array($old->rows('SELECT id, name, alias FROM maps ORDER BY id'), false);
        foreach ($rows as $row) {
            if (($name = MapName::clean($row['name'])) !== null) {
                $maps[NameFolding::fold($name)] = $name;
            }
        }
        /** @var array<string, true> $taken folded aliases */
        $taken = [];
        foreach ($rows as $row) {
            $report->at('Maps', (int) $row['id']);
            $name = MapName::clean($row['name']);
            $alias = MapName::clean($row['alias']);
            if ($name === null || $alias === null || NameFolding::fold($alias) === NameFolding::fold($name)) {
                continue;
            }
            $key = NameFolding::fold($alias);
            if (isset($maps[$key]) || isset($taken[$key])) {
                $report->note('Aliases of maps that mean another map already, left out', sprintf('%s for %s', $alias, $name));
                continue;
            }
            $taken[$key] = true;
            $this->entityManager->persist(new MapAliasEntity($alias, $name));
        }
        $this->entityManager->flush();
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
