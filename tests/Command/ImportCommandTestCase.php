<?php

declare(strict_types=1);

namespace App\Tests\Command;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * An import reads the database of an old website and writes into an empty
 * BZOWL. Here the old one is a small SQLite file with only the columns the
 * import reads, and the example data is gone until the rollback on teardown.
 */
abstract class ImportCommandTestCase extends KernelTestCase
{
    protected EntityManagerInterface $entityManager;
    protected Connection $old;
    protected CommandTester $tester;
    private string $oldFile;

    /** @return list<string> the tables of the old database, as SQL */
    abstract protected function oldTables(): array;

    abstract protected function commandName(): string;

    /** @return array<string, mixed> */
    protected function arguments(): array
    {
        return ['database-url' => 'sqlite:///' . $this->oldFile];
    }

    protected function setUp(): void
    {
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();
        foreach ($this->entityManager->getMetadataFactory()->getAllMetadata() as $metadata) {
            $connection->executeStatement('DELETE FROM ' . $metadata->getTableName());
        }

        $this->oldFile = tempnam(sys_get_temp_dir(), 'old-website-');
        $this->old = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => $this->oldFile]);
        foreach ($this->oldTables() as $sql) {
            $this->old->executeStatement($sql);
        }

        $this->tester = new CommandTester((new Application(static::$kernel))->find($this->commandName()));
    }

    protected function tearDown(): void
    {
        foreach ($this->reportFiles() as $file) {
            unlink($file);
        }
        $this->old->close();
        unlink($this->oldFile);
        $this->entityManager->getConnection()->rollBack();
        $this->entityManager->close();
        parent::tearDown();
    }

    /** Answers the question for the password with nothing, and the one whether to write. */
    protected function runImport(bool $write = true): int
    {
        $this->tester->setInputs(['', $write ? 'yes' : 'no']);

        return $this->tester->execute($this->arguments());
    }

    protected function import(): void
    {
        self::assertSame(Command::SUCCESS, $this->runImport(), $this->tester->getDisplay());
        $this->entityManager->clear();
    }

    /** What the operator can read: the screen, and the file with the names. */
    protected function report(): string
    {
        return $this->screen() . implode('', array_map(file_get_contents(...), $this->reportFiles()));
    }

    /** Without the line breaks of the terminal. */
    protected function screen(): string
    {
        return (string) preg_replace('/\s+/', ' ', $this->tester->getDisplay());
    }

    /** @return list<mixed> */
    protected function stored(string $sql, mixed ...$parameters): array
    {
        return $this->entityManager->getConnection()->fetchFirstColumn($sql, $parameters);
    }

    protected function assertNothingStored(): void
    {
        foreach ($this->entityManager->getMetadataFactory()->getAllMetadata() as $metadata) {
            self::assertSame([0], $this->stored('SELECT COUNT(*) FROM ' . $metadata->getTableName()), $metadata->getTableName());
        }
    }

    /** @return list<string> */
    private function reportFiles(): array
    {
        return glob(static::getContainer()->getParameter('kernel.project_dir') . '/var/import-report-test-*.txt') ?: [];
    }
}
