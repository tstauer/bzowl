<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\NewsEntity;
use App\Entity\PathEntity;
use App\Entity\StaticPagesEntity;
use App\Entity\UserEntity;
use App\Enum\UserStatusEnum;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:migrate_v2', description: 'Migrates the database to v2.')]
final class MigrateV2Command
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
        $io->note('Starting database migration to v2...');

        $this->migrateUsers($io);
        $this->migrateStaticPages($io);
        $this->migrateCmsPaths($io);
        $this->migrateNews($io);

        $io->success('Database migration to v2 completed.');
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
            $user->status = UserStatusEnum::from($row['status']);
            $user->setPassword(null);

            $this->entityManager->persist($user);
        }

        $this->entityManager->flush();
    }

    private function migrateStaticPages(SymfonyStyle $io): void
    {
        $query = 'SELECT * FROM static_pages';
        $stmt = $this->entityManager->getConnection()->executeQuery($query);

        while ($row = $stmt->fetchAssociative()) {
            $io->text('Migrating static page ' . $row['page']);
            $staticPage = new StaticPagesEntity();
            $staticPage->setAuthor($row['author']);
            $staticPage->setPage($row['page']);
            $staticPage->setContent($row['content']);
            $staticPage->setRawContent($row['raw_content']);
            $staticPage->setLastModified(new DateTimeImmutable($row['last_modified']));
            $this->entityManager->persist($staticPage);
        }

        $this->entityManager->flush();
    }

    private function migrateCmsPaths(SymfonyStyle $io): void
    {
        $query = 'SELECT * FROM cms_paths';
        $stmt = $this->entityManager->getConnection()->executeQuery($query);

        while ($row = $stmt->fetchAssociative()) {
            $io->text('Migrating path ' . $row['request_path']);
            $staticPage = new PathEntity();
            $staticPage->setRequestPath($row['request_path']);
            $staticPage->setTitle($row['title']);
            $staticPage->setAddon('staticPageEditor');
            $this->entityManager->persist($staticPage);
        }

        $this->entityManager->flush();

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
            $news->page = $row['page'];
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
