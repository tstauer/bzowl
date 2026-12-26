<?php

declare(strict_types=1);

namespace App\Service\Import;

use App\Controller\BanController;
use App\Entity\NewsEntity;
use App\Entity\PathEntity;
use App\Entity\StaticPagesEntity;
use App\Entity\TeamEntity;
use App\Entity\UserBanEntity;
use App\Entity\UserEntity;
use App\Enum\FixedPageEnum;
use App\Enum\UserStatusEnum;
use App\Service\HomePageService;
use App\Service\StaticPageAddressChecker;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * The time a player joined and was last here is in UTC, every other time in
 * the time zone of the old website. It stored names as HTML ("&amp;").
 */
final readonly class BzOwlWebsite implements OldWebsite
{
    private const int DEFAULT_PORT = 5154;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        private StaticPageAddressChecker $addressChecker,
        private PlayerImport $playerImport,
        private TeamImport $teamImport,
        private ServerImport $serverImport,
        private OldCountryNames $countryNames,
        private BzOwlMatches $matches,
        private BzOwlMessages $messages,
    ) {
    }

    public function columns(OldDatabase $old): array
    {
        return [
            'users' => ['id', 'external_id', 'teamid', 'name', 'status'],
            'users_profile' => ['id', 'userid', 'location', 'raw_user_comment', 'raw_admin_comments', 'joined', 'last_login', 'logo_url'],
            'countries' => ['id', 'name'],
            'teams' => ['id', 'name', 'leader_userid'],
            'teams_overview' => ['teamid', 'deleted', self::joinableColumn($old)],
            'teams_profile' => ['teamid', 'description', 'raw_description', 'created', 'logo_url'],
            'matches' => ['id', 'userid', 'timestamp', 'team1_id', 'team2_id', 'team1_points', 'team2_points', 'duration'],
            'matches_edit_stats' => ['id', 'match_id', 'userid'],
            'pmsystem_msg_storage' => ['id', 'author_id', 'subject', 'timestamp', 'message'],
            'pmsystem_msg_users' => ['msgid', 'userid', 'folder', 'msg_status', 'msg_replied_to_msgid'],
            'servertracker' => ['id', 'servername', 'serveraddress', 'owner'],
            'newssystem' => ['id', 'title', 'timestamp', 'author', 'msg', 'raw_msg', 'page'],
            'static_pages' => ['author', 'page', 'content', 'raw_content', 'last_modified'],
            'cms_paths' => ['id', 'request_path', 'title', 'addon'],
        ];
    }

    public function values(): array
    {
        return [
            'users' => ['status' => ['active', 'deleted', 'login disabled', 'banned']],
            'teams_overview' => ['deleted' => ['0', '1', '2', '3', '4']],
            'pmsystem_msg_users' => ['folder' => ['inbox', 'outbox'], 'msg_status' => ['new', 'read']],
        ];
    }

    public function version(OldDatabase $old): string
    {
        $version = $old->hasColumn('misc_data', 'db.version') ? $old->pairs('SELECT 1, MAX(`db.version`) FROM misc_data')[1] : null;

        return sprintf('It is version %s; this command was made for version 5.', $version ?? 'unknown');
    }

    public function import(OldDatabase $old, ImportReport $report): void
    {
        $this->importPlayers($old, $report);
        $this->importTeams($old, $report);
        $this->importServers($old, $report);
        $this->importNews($old, $report);
        $this->importPages($old, $report);
        $this->messages->import($old, $report);
        $this->matches->import($old, $report);
    }

    /** Addresses the players typed in; many are gone by now. */
    public function pictures(OldDatabase $old): array
    {
        $pictures = [];
        $sources = [
            [UserEntity::class, "SELECT u.id, u.name, MAX(p.logo_url) AS logo_url FROM users u JOIN users_profile p ON p.userid = u.id WHERE p.logo_url <> '' AND u.status IN ('active', 'banned') GROUP BY u.id, u.name ORDER BY u.id"],
            [TeamEntity::class, "SELECT t.id, t.name, p.logo_url FROM teams t JOIN teams_profile p ON p.teamid = t.id JOIN teams_overview o ON o.teamid = t.id WHERE p.logo_url <> '' AND o.deleted <> 2 ORDER BY t.id"],
        ];
        foreach ($sources as [$class, $sql]) {
            foreach ($old->rows($sql) as $row) {
                $pictures[] = new OldPicture($class, (int) $row['id'], self::decode($row['name']), trim($row['logo_url']));
            }
        }

        return $pictures;
    }

    /** Two databases of version 5 can differ here: the later one has the shorter name. */
    private static function joinableColumn(OldDatabase $old): string
    {
        return $old->hasColumn('teams_overview', 'open') ? 'open' : 'any_teamless_player_can_join';
    }

    private static function decode(?string $html): string
    {
        return html_entity_decode((string) $html, ENT_QUOTES | ENT_HTML5);
    }

    private function importPlayers(OldDatabase $old, ImportReport $report): void
    {
        $report->at('Players');
        $missing = $old->pairs(
            'SELECT s.author_id, MIN(s.timestamp) FROM pmsystem_msg_storage s JOIN pmsystem_msg_users c ON c.msgid = s.id
            LEFT JOIN users u ON u.id = s.author_id WHERE s.author_id <> 0 AND u.id IS NULL GROUP BY s.author_id',
        );
        $taken = $this->playerImport->import($this->players($old, $missing, $report), $report);
        $report->count('Players', $old->count('users') + count($missing), $taken);

        // The old website's "banned" kept players out of everything. Here a ban
        // is for league matches only and leaves the account active; the old
        // website kept no reason, date, or end.
        $report->at('Bans');
        $bans = 0;
        foreach ($old->rows("SELECT id FROM users WHERE status = 'banned'") as $row) {
            ++$bans;
            $this->entityManager->persist(new UserBanEntity($this->player((int) $row['id']), 'Banned on the old website.', null, null, null));
        }
        $this->write();
        $report->count('Bans', $bans, $bans);
    }

    /**
     * @param array<int, string> $missing who wrote a message somebody still has => when
     *
     * @return iterable<OldPlayer>
     */
    private function players(OldDatabase $old, array $missing, ImportReport $report): iterable
    {
        // Who keeps a name that two have: whoever was here last.
        $rows = $old->rows(
            'SELECT u.id, u.name, u.external_id, u.status, p.raw_user_comment, p.raw_admin_comments, p.joined, p.last_login, c.name AS country
            FROM users u LEFT JOIN users_profile p ON p.id = (SELECT MIN(first.id) FROM users_profile first WHERE first.userid = u.id) LEFT JOIN countries c ON c.id = p.location
            ORDER BY p.last_login DESC, u.id',
        );
        foreach ($rows as $row) {
            $report->at('Players', (int) $row['id']);
            yield new OldPlayer(
                (int) $row['id'],
                self::decode($row['name']),
                trim($row['external_id']),
                match ($row['status']) {
                    'deleted' => UserStatusEnum::DELETED,
                    'login disabled' => UserStatusEnum::LOGIN_DISABLED,
                    default => UserStatusEnum::ACTIVE,
                },
                OldDatabase::time($row['joined']),
                OldDatabase::time($row['last_login']),
                $this->countryNames->code((string) $row['country']),
                description: (string) $row['raw_user_comment'],
                adminComments: (string) $row['raw_admin_comments'],
            );
        }
        // The old website deleted the rows of some players for good.
        foreach ($missing as $id => $time) {
            $report->at('Players', $id);
            $report->note('Players that were missing', 'Deleted player ' . $id);
            yield new OldPlayer($id, 'Deleted player ' . $id, '', UserStatusEnum::DELETED, $old->localTime($time), null);
        }
    }

    private function importTeams(OldDatabase $old, ImportReport $report): void
    {
        $report->at('Teams');
        /** @var array<int, list<int>> $members */
        $members = [];
        foreach ($old->rows("SELECT id, teamid FROM users WHERE teamid <> 0 AND status <> 'deleted' ORDER BY id") as $row) {
            $members[(int) $row['teamid']][] = (int) $row['id'];
        }

        /** @var array<int, string> $firstMatch */
        $firstMatch = [];
        foreach (['team1_id', 'team2_id'] as $side) {
            foreach ($old->pairs(sprintf('SELECT %1$s, MIN(timestamp) FROM matches GROUP BY %1$s', $side)) as $id => $time) {
                $firstMatch[$id] = min($firstMatch[$id] ?? $time, $time);
            }
        }
        $missing = array_diff_key($firstMatch, $old->pairs('SELECT id, 1 FROM teams'));
        $taken = $this->teamImport->import($this->teams($old, $firstMatch, $missing, $report), $members, $report);
        $report->count('Teams', $old->count('teams') + count($missing), $taken);
    }

    /**
     * @param array<int, string> $firstMatch team => when
     * @param array<int, string> $missing    the same for those without a row
     *
     * @return iterable<OldTeam>
     */
    private function teams(OldDatabase $old, array $firstMatch, array $missing, ImportReport $report): iterable
    {
        $joinable = self::joinableColumn($old);
        $rows = $old->rows(sprintf(
            'SELECT t.id, t.name, t.leader_userid, o.deleted, o.`%s` AS joinable, p.description, p.raw_description, p.created
            FROM teams t LEFT JOIN teams_overview o ON o.teamid = t.id LEFT JOIN teams_profile p ON p.teamid = t.id
            ORDER BY CASE o.deleted WHEN 2 THEN 1 ELSE 0 END, t.id',
            $joinable,
        ));
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $report->at('Teams', $id);
            $isGone = (int) ($row['deleted'] ?? 2) === 2;
            if ($isGone && !isset($firstMatch[$id])) {
                // As on this website: without a match, nothing depends on it.
                continue;
            }
            // The newer website stored the names as they are.
            $name = $joinable === 'open' ? $row['name'] : self::decode($row['name']);

            yield new OldTeam(
                $id,
                $name,
                $old->localTime($row['created']) ?? $old->localTime($firstMatch[$id] ?? null),
                $isGone,
                (int) $row['joinable'] === 1,
                (int) $row['leader_userid'],
                self::description((string) $row['description'], (string) $row['raw_description'], $name, $report),
            );
        }
        // Else their matches would be lost for the other team, too.
        foreach ($missing as $id => $time) {
            $report->at('Teams', $id);
            $report->note('Teams that were missing', 'Deleted team ' . $id);
            yield new OldTeam($id, 'Deleted team ' . $id, $old->localTime($time), isGone: true);
        }
    }

    /**
     * The HTML the old website made of its marks ("[b]") is Markdown, too.
     * But the newer one no longer renewed it when the text changed.
     */
    private static function description(string $html, string $source, string $team, ImportReport $report): string
    {
        $letters = static fn(string $text): string => (string) preg_replace('/[^\p{L}\p{N}]/u', '', $text);
        $isCurrent = $letters(self::decode(strip_tags($html))) === $letters((string) preg_replace('/\[[^\]]*\]/', '', $source));
        if ($isCurrent || $source === '') {
            return $html;
        }
        if (preg_match('/\[\w+[^\]]*\]/', $source) === 1) {
            $report->note('Team descriptions with marks such as [b]', $team);
        }

        return $source;
    }

    private function importServers(OldDatabase $old, ImportReport $report): void
    {
        $report->at('Servers');
        $report->count('Servers', $old->count('servertracker'), $this->serverImport->import($this->servers($old, $report), $report));
    }

    /** @return iterable<OldServer> */
    private function servers(OldDatabase $old, ImportReport $report): iterable
    {
        foreach ($old->rows('SELECT * FROM servertracker ORDER BY id') as $row) {
            $report->at('Servers', (int) $row['id']);
            [$host, $port] = explode(':', trim($row['serveraddress']), 2) + [1 => ''];
            $name = trim((string) $row['servername']);

            yield new OldServer((int) $row['id'], $name === '' ? $host : mb_substr($name, 0, 100), $host, (int) $port ?: self::DEFAULT_PORT, mb_substr($row['owner'], 0, 180));
        }
    }

    private function importNews(OldDatabase $old, ImportReport $report): void
    {
        $report->at('News');
        $taken = 0;
        // It stored who wrote an entry by name only.
        $authors = $old->pairs('SELECT name, MAX(id) FROM users GROUP BY name');
        foreach ($old->rows('SELECT * FROM newssystem ORDER BY id') as $row) {
            $report->at('News', (int) $row['id']);
            $author = $authors[$row['author'] ?? ''] ?? null;

            $entry = new NewsEntity();
            $entry->id = (int) $row['id'];
            $entry->title = $row['title'];
            // The HTML the old website made of its marks ("[b]") is Markdown, too.
            $entry->rawContent = (string) $row['msg'] !== '' ? $row['msg'] : (string) $row['raw_msg'];
            // It stored the address as somebody typed it: "Bans/", but also "bans/".
            $entry->page = strtolower(trim($row['page'], '/')) === 'bans' ? BanController::OLD_PAGE : HomePageService::NEWS_PAGE;
            $entry->author = $author === null ? null : $this->player((int) $author);
            $entry->authorOverride = $author === null && $row['author'] !== null ? self::decode($row['author']) : null;
            $entry->createdAt = $old->localTime($row['timestamp']) ?? $this->clock->now();
            $this->entityManager->persist($entry);
            ++$taken;
        }
        $this->write();
        $report->count('News', $old->count('newssystem'), $taken);
    }

    /**
     * Only pages an admin wrote (rules, FAQ) come over: the other rows of
     * cms_paths named parts of the old website, such as the teams, which have
     * their own routes here. The texts are HTML, so they have no first version
     * and stay marked as old ones.
     */
    private function importPages(OldDatabase $old, ImportReport $report): void
    {
        $report->at('Pages');
        $addresses = new PageAddresses($this->addressChecker);
        $found = $taken = 0;
        $rows = $old->rows(
            "SELECT c.id, c.request_path, c.title, s.author, s.content, s.raw_content, s.last_modified
            FROM cms_paths c LEFT JOIN static_pages s ON s.page = c.request_path WHERE c.addon = 'staticPageEditor' ORDER BY c.id",
        );
        foreach ($rows as $row) {
            ++$found;
            $report->at('Pages', (int) $row['id']);
            // The home page has a route of its own, but the text above its news comes over.
            $address = trim($row['request_path'], '/') === '' ? '/' : $addresses->take($row['request_path'], $row['title']);
            if ($address !== '/' && $row['title'] !== FixedPageEnum::tryFromAddress($address)?->title()) {
                $this->entityManager->persist((new PathEntity())->setRequestPath($address)->setTitle($row['title'])->setAddon('staticPageEditor'));
            }
            if ($row['content'] !== null) {
                $page = new StaticPagesEntity();
                $page->setPage($address);
                $page->setAuthor((int) $row['author']);
                $page->setContent($row['content']);
                $page->setRawContent($row['raw_content']);
                $page->setLastModified($old->localTime($row['last_modified']) ?? $this->clock->now());
                $this->entityManager->persist($page);
            }
            ++$taken;
        }
        $this->write();
        $report->count('Pages', $found, $taken);
    }

    private function player(int $id): UserEntity
    {
        return $this->entityManager->getReference(UserEntity::class, $id);
    }

    /** Each part goes to the database at its end, so the next one starts with an empty memory. */
    private function write(): void
    {
        $this->entityManager->flush();
        $this->entityManager->clear();
    }
}
