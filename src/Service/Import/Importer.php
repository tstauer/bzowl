<?php

declare(strict_types=1);

namespace App\Service\Import;

use App\Entity\MatchEntity;
use App\Entity\MessageEntity;
use App\Entity\NewsEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Exception\ImportStoppedException;
use App\Repository\MatchRepository;
use App\Service\MatchRatingService;
use DateTimeZone;
use Doctrine\DBAL\Driver\Exception as DriverException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Id\AssignedGenerator;
use Doctrine\ORM\Mapping\ClassMetadata;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Throwable;

/**
 * Takes over the data of an old website, all of it or nothing
 * (docs/operations/import.md).
 *
 * It writes twice: first as a trial that is taken back, which gives an exact
 * report and meets every failure before the operator says yes; then for good.
 */
final readonly class Importer
{
    /** They keep their old numbers, so old links can lead to them. */
    private const array WITH_OLD_ID = [UserEntity::class, TeamEntity::class, MatchEntity::class, NewsEntity::class, MessageEntity::class];

    public function __construct(
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        private MatchRepository $matchRepository,
        private MatchRatingService $ratingService,
        private PictureImport $pictureImport,
        #[Autowire('%kernel.project_dir%/var')]
        private string $reportDirectory,
        #[Autowire('%kernel.environment%')]
        private string $environment,
        #[Autowire('%kernel.debug%')]
        private bool $isDebug,
    ) {
    }

    /**
     * @param DateTimeZone $zone              of the times the old website did not store in UTC
     * @param string|null  $webAddress        of the old website, when it stored its pictures as paths
     * @param int|null     $gameServerAccount under which game servers reported matches, when the old website had such an account
     */
    public function run(OldWebsite $website, string $databaseAddress, SymfonyStyle $io, DateTimeZone $zone = new DateTimeZone('UTC'), ?string $webAddress = null, ?int $gameServerAccount = null): int
    {
        try {
            OldDatabase::refusePassword($databaseAddress);
            $this->stopInDebugMode();
            $this->stopUnlessEmpty();
            $old = OldDatabase::open($databaseAddress, $io->askHidden('Password of the old database (empty for none)', static fn(?string $password): ?string => $password), $zone, $gameServerAccount);
            $this->stopAtUnknownTables($website, $old);
        } catch (ImportStoppedException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $this->keepOldIds();
        $io->text('Trial run: everything is written once and taken back.');
        $report = $this->write($website, $old, $io);
        if ($report === null) {
            return Command::FAILURE;
        }
        $this->show($report, 'report', $io);

        if (!$io->confirm('Write the data into this website?', false)) {
            $io->info('Nothing was written.');

            return Command::SUCCESS;
        }

        // Before the transaction, which would stay open for as long as other websites take to answer.
        $pictures = $website->pictures($old);
        $io->text(sprintf('Fetching the pictures: %d.', count($pictures)));
        $pictureReport = new ImportReport();
        $fetched = $this->pictureImport->fetch($pictures, $webAddress, $pictureReport);
        if ($this->write($website, $old, $io, $fetched) === null) {
            $this->pictureImport->remove($fetched);

            return Command::FAILURE;
        }
        $this->show($pictureReport, 'pictures', $io);
        $io->success('The data of the old website is taken over.');

        return Command::SUCCESS;
    }

    /**
     * @param array<string, OldPicture>|null $pictures null for the trial, which is taken back
     *
     * @return ImportReport|null null when it failed; the operator has been told, and nothing stays written
     */
    private function write(OldWebsite $website, OldDatabase $old, SymfonyStyle $io, ?array $pictures = null): ?ImportReport
    {
        $report = new ImportReport();
        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();
        try {
            // Again: somebody may have logged in since.
            $this->stopUnlessEmpty();
            $website->import($old, $report);
            $this->rateMatches($report);
            if ($pictures === null) {
                $connection->rollBack();
            } else {
                $this->pictureImport->assign($pictures);
                $connection->commit();
            }

            return $report;
        } catch (Throwable $exception) {
            $connection->rollBack();
            $io->error($exception instanceof ImportStoppedException ? $exception->getMessage() : self::describe($exception, $report));

            return null;
        } finally {
            $this->entityManager->clear();
        }
    }

    private function rateMatches(ImportReport $report): void
    {
        $report->at('Ratings');
        $first = $this->matchRepository->findFirst();
        if ($first !== null) {
            $this->ratingService->replayFrom($first->timestamp);
            $this->entityManager->flush();
        }
    }

    /**
     * Where it failed, but not the message: that can quote what was being
     * written, such as a private message.
     */
    private static function describe(Throwable $exception, ImportReport $report): string
    {
        $cause = $exception;
        while (!$cause instanceof DriverException && $cause->getPrevious() !== null) {
            $cause = $cause->getPrevious();
        }
        $state = $cause instanceof DriverException ? $cause->getSQLState() : null;

        return sprintf(
            'The import failed. Nothing was written. Where: %s. What: %s%s in %s, line %d.',
            $report->place(),
            $exception::class,
            $state === null ? '' : sprintf(' (SQLSTATE %s)', $state),
            basename($exception->getFile()),
            $exception->getLine(),
        );
    }

    /** There every query is logged with its values, private messages included. */
    private function stopInDebugMode(): void
    {
        if ($this->isDebug && $this->environment !== 'test') {
            throw new ImportStoppedException('Run this command with --no-debug. Else the log would get every private message.');
        }
    }

    private function stopUnlessEmpty(): void
    {
        foreach ($this->entityManager->getMetadataFactory()->getAllMetadata() as $metadata) {
            $table = $metadata->getTableName();
            if ($this->entityManager->getConnection()->fetchOne(sprintf('SELECT 1 FROM %s LIMIT 1', $table)) !== false) {
                throw new ImportStoppedException(sprintf('This website is not empty: the table %s has rows. Import before anybody logs in.', $table));
            }
        }
    }

    private function stopAtUnknownTables(OldWebsite $website, OldDatabase $old): void
    {
        $missing = [];
        foreach ($website->columns($old) as $table => $columns) {
            foreach ($columns as $column) {
                if (!$old->hasColumn($table, $column)) {
                    $missing[] = $table . '.' . $column;
                }
            }
        }
        if ($missing !== []) {
            throw new ImportStoppedException(sprintf('The old database looks different from what this command knows. %s Missing: %s.', $website->version($old), implode(', ', $missing)));
        }

        $unknown = [];
        foreach ($website->values() as $table => $columns) {
            foreach ($columns as $column => $known) {
                foreach ($old->rows(sprintf('SELECT `%1$s` AS value, COUNT(*) AS number FROM `%2$s` GROUP BY `%1$s`', $column, $table)) as $row) {
                    if (!in_array((string) $row['value'], $known, true)) {
                        $unknown[] = sprintf('%s.%s is "%s" in %d %s.', $table, $column, $row['value'], $row['number'], (int) $row['number'] === 1 ? 'row' : 'rows');
                    }
                }
            }
        }
        if ($unknown !== []) {
            throw new ImportStoppedException('The old database has values this command does not know. ' . implode(' ', $unknown));
        }
    }

    private function keepOldIds(): void
    {
        foreach (self::WITH_OLD_ID as $class) {
            $metadata = $this->entityManager->getClassMetadata($class);
            $metadata->setIdGeneratorType(ClassMetadata::GENERATOR_TYPE_NONE);
            $metadata->setIdGenerator(new AssignedGenerator());
        }
    }

    private function show(ImportReport $report, string $title, SymfonyStyle $io): void
    {
        $io->table(['', 'Found', 'Taken over', 'Left out'], array_map(
            static fn(string $what, array $count): array => [$what, $count['found'], $count['taken'], $count['found'] - $count['taken']],
            array_keys($report->counts),
            $report->counts,
        ));
        $io->text($report->hints);
        if ($report->notes === []) {
            return;
        }

        $io->listing(array_map(
            static fn(string $what, array $which): string => sprintf('%s: %d', $what, count($which)),
            array_keys($report->notes),
            $report->notes,
        ));

        $names = '';
        foreach ($report->notes as $what => $which) {
            $names .= $what . "\n  " . implode("\n  ", $which) . "\n\n";
        }
        // Names of players and the like: for the operator only.
        $file = sprintf('%s/import-%s-%s-%s.txt', $this->reportDirectory, $title, $this->environment, $this->clock->now()->format('Y-m-d-His'));
        touch($file);
        chmod($file, 0600);
        file_put_contents($file, $names);
        $io->text(sprintf('Which ones: %s. Delete the file when you are done with it.', $file));
    }
}
