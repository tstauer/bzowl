<?php

declare(strict_types=1);

namespace App\Tests\Command;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManagerInterface;
use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\Local\LocalFilesystemAdapter;
use League\Flysystem\StorageAttributes;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\HttpClientInterface;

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
    /** @var array<string, MockResponse> address => answer; every other address answers 404 */
    protected array $web = [];
    /** @var list<string> */
    protected array $askedFor = [];
    protected FilesystemOperator $pictures;
    private string $oldFile;
    private string $pictureDirectory;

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

        static::getContainer()->set(HttpClientInterface::class, new MockHttpClient(
            function (string $method, string $address): MockResponse {
                $this->askedFor[] = $address;

                return $this->web[$address] ?? new MockResponse('', ['http_code' => 404]);
            },
        ));
        $this->pictureDirectory = sys_get_temp_dir() . '/pictures-' . bin2hex(random_bytes(6));
        $this->pictures = new Filesystem(new LocalFilesystemAdapter($this->pictureDirectory));
        static::getContainer()->set('avatar.storage', $this->pictures);

        $this->tester = new CommandTester((new Application(static::$kernel))->find($this->commandName()));
    }

    protected function tearDown(): void
    {
        foreach ($this->reportFiles() as $file) {
            unlink($file);
        }
        $this->old->close();
        unlink($this->oldFile);
        new \Symfony\Component\Filesystem\Filesystem()->remove($this->pictureDirectory);
        $this->entityManager->getConnection()->rollBack();
        $this->entityManager->close();
        parent::tearDown();
    }

    /**
     * Answers the question for the password with nothing, and the one whether to write.
     *
     * @param array<string, string> $options
     */
    protected function runImport(bool $write = true, array $options = []): int
    {
        $this->tester->setInputs(['', $write ? 'yes' : 'no']);

        return $this->tester->execute([...$this->arguments(), ...$options]);
    }

    /** @param array<string, string> $options */
    protected function import(array $options = []): void
    {
        self::assertSame(Command::SUCCESS, $this->runImport(options: $options), $this->tester->getDisplay());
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

    /** The smallest PNG there is. */
    protected static function png(): string
    {
        return (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', true);
    }

    /** @return list<string> */
    protected function storedPictures(): array
    {
        return array_values($this->pictures->listContents('')->map(static fn(StorageAttributes $file): string => $file->path())->toArray());
    }

    /** @return list<string> */
    private function reportFiles(): array
    {
        return glob(static::getContainer()->getParameter('kernel.project_dir') . '/var/import-*-test-*.txt') ?: [];
    }
}
