<?php

declare(strict_types=1);

namespace App\Command;

use App\Controller\BanController;
use App\Entity\NewsEntity;
use App\Entity\PathEntity;
use App\Entity\StaticPagesEntity;
use App\Entity\UserBanEntity;
use App\Entity\UserEntity;
use App\Enum\UserStatusEnum;
use App\Service\HomePageService;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use UnexpectedValueException;

#[AsCommand(name: 'app:import:bz-owl', description: 'Take over the data of a bz-owl database.')]
final class ImportBzOwlCommand
{
    public function __construct(public EntityManagerInterface $entityManager)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $this->migrate($io);

        return Command::SUCCESS;
    }

    private function migrate(SymfonyStyle $io): void
    {
        $io->note('Taking over the data of the old website...');

        $this->migrateUsers($io);
        $this->migrateStaticPages($io);
        $this->migrateCmsPaths($io);
        $this->migrateNews($io);

        $io->success('The data of the old website is taken over.');
    }

    private function migrateUsers(SymfonyStyle $io): void
    {
        $query = 'SELECT * FROM users';
        $stmt = $this->entityManager->getConnection()->executeQuery($query);

        // old usernames where not unique :(
        // use a lookup table to avoid duplicate entries
        $usernames = [];

        while ($row = $stmt->fetchAssociative()) {
            $username = $row['name'];
            if (in_array($username, $usernames, true)) {
                $username .= '_' . $row['id'];
            }
            $usernames[] = $username;

            $io->text('Migrating user ' . $username);
            $user = new UserEntity();
            $user->username = $username;
            $user->bzbbId = $row['external_id'];
            $user->setPassword(null);
            $this->entityManager->persist($user);

            // The old website's "banned" kept players out of everything. Here
            // a ban is for league matches only and leaves the account active;
            // the old website kept no reason, date, or end.
            if ($row['status'] === 'banned') {
                $user->status = UserStatusEnum::ACTIVE;
                $this->entityManager->persist(new UserBanEntity($user, 'Banned on the old website.', null, null, null));
            } else {
                $user->status = $this->status($row['status'], $username);
            }
        }

        $this->entityManager->flush();
    }

    /**
     * The old website wrote "login disabled" with a space, the new one
     * "disabled". A value nobody planned for stops the migration, so no
     * account comes over with a status that means something else.
     */
    private function status(string $old, string $username): UserStatusEnum
    {
        return match ($old) {
            'active' => UserStatusEnum::ACTIVE,
            'deleted' => UserStatusEnum::DELETED,
            'login disabled' => UserStatusEnum::LOGIN_DISABLED,
            default => throw new UnexpectedValueException(sprintf(
                'The account "%s" has the status "%s", which cannot be taken over.',
                $username,
                $old,
            )),
        };
    }

    private function migrateStaticPages(SymfonyStyle $io): void
    {
        $query = 'SELECT * FROM static_pages';
        $stmt = $this->entityManager->getConnection()->executeQuery($query);

        while ($row = $stmt->fetchAssociative()) {
            $io->text('Migrating static page ' . $row['page']);
            $staticPage = new StaticPagesEntity();
            $staticPage->setAuthor($row['author']);
            $staticPage->setPage($this->address($row['page']));
            $staticPage->setContent($row['content']);
            $staticPage->setRawContent($row['raw_content']);
            $staticPage->setLastModified(new DateTimeImmutable($row['last_modified']));
            $this->entityManager->persist($staticPage);
        }

        $this->entityManager->flush();
    }

    /**
     * Only pages an admin wrote (rules, FAQ) come over: the other rows of the
     * table named parts of the old website, such as the teams, which have
     * their own routes here. The home page has one, too; its old text comes
     * over with the texts of the pages.
     */
    private function migrateCmsPaths(SymfonyStyle $io): void
    {
        $query = "SELECT * FROM cms_paths WHERE addon = 'staticPageEditor' AND request_path <> '/'";
        $stmt = $this->entityManager->getConnection()->executeQuery($query);

        while ($row = $stmt->fetchAssociative()) {
            $io->text('Migrating path ' . $row['request_path']);
            $path = new PathEntity();
            $path->setRequestPath($this->address($row['request_path']));
            $path->setTitle($row['title']);
            $path->setAddon('staticPageEditor');
            $this->entityManager->persist($path);
        }

        $this->entityManager->flush();
    }

    /** The old website stored "Rules/", a request here asks for "/Rules/". */
    private function address(string $oldPath): string
    {
        return '/' . ltrim($oldPath, '/');
    }

    /**
     * The old website stored the path of the page an entry was written on, as
     * typed in the address: "News/", but also "news/". The lists here ask for
     * one exact name each.
     */
    private function newsPage(string $oldPath): string
    {
        return match (strtolower($oldPath)) {
            'news/' => HomePageService::NEWS_PAGE,
            'bans/' => BanController::OLD_PAGE,
            default => $oldPath,
        };
    }

    private function migrateNews(SymfonyStyle $io): void
    {
        $query = 'SELECT * FROM newssystem';
        $stmt = $this->entityManager->getConnection()->executeQuery($query);

        $userRepository = $this->entityManager->getRepository(UserEntity::class);

        while ($row = $stmt->fetchAssociative()) {
            $io->text('Migrating news entry ' . $row['title']);
            $news = new NewsEntity();
            $news->title = $row['title'];
            $news->content = $row['msg'];
            $news->rawContent = $row['raw_msg'];
            $news->page = $this->newsPage($row['page']);
            $news->createdAt = new DateTimeImmutable($row['timestamp']);

            // resolve the legacy author string to a user where possible
            $author = $row['author'] !== null ? $userRepository->findOneBy(['username' => $row['author']]) : null;
            if ($author instanceof UserEntity) {
                $news->author = $author;
            } else {
                $news->authorOverride = $row['author'];
            }

            $this->entityManager->persist($news);
        }

        $this->entityManager->flush();
    }
}
