<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Repository\UserRepository;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Two requests with the same form at the same moment both find nothing stored
 * yet. The database has the last word: one author cannot store two rows with
 * the same one-time key (SubmissionKeyType). Rows from before the key existed
 * have none and stay as they are.
 */
final class SubmissionKeyConstraintTest extends KernelTestCase
{
    private const string KEY = '0123456789abcdef0123456789abcdef';

    private Connection $connection;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->connection = static::getContainer()->get('doctrine')->getConnection();
        $this->connection->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->connection->rollBack();
        parent::tearDown();
    }

    #[DataProvider('tables')]
    public function testOneAuthorCannotStoreTheSameKeyTwice(string $table, string $author, array $row): void
    {
        $referee = $this->userId('referee1');
        $this->connection->insert($table, [...$row, $author => $referee, 'submission_key' => self::KEY]);

        $this->expectException(UniqueConstraintViolationException::class);

        $this->connection->insert($table, [...$row, $author => $referee, 'submission_key' => self::KEY]);
    }

    #[DataProvider('tables')]
    public function testAnotherAuthorMayUseTheSameKey(string $table, string $author, array $row): void
    {
        $this->connection->insert($table, [...$row, $author => $this->userId('referee1'), 'submission_key' => self::KEY]);
        $this->connection->insert($table, [...$row, $author => $this->userId('admin1'), 'submission_key' => self::KEY]);

        self::assertSame(2, $this->rowsWithKey($table, self::KEY));
    }

    #[DataProvider('tables')]
    public function testRowsWithoutAKeyAreNotLimited(string $table, string $author, array $row): void
    {
        $referee = $this->userId('referee1');
        $before = $this->rowsOf($table, $author, $referee);

        $this->connection->insert($table, [...$row, $author => $referee]);
        $this->connection->insert($table, [...$row, $author => $referee]);

        self::assertSame($before + 2, $this->rowsOf($table, $author, $referee));
    }

    /** @return iterable<string, array{string, string, array<string, mixed>}> table, author column, the other columns */
    public static function tables(): iterable
    {
        yield 'match' => ['bzowl_match', 'created_by', [
            'timestamp' => '2027-02-01 12:00:00',
            'duration' => '+P00Y00M00DT00H30M00S',
            'type' => 'official',
            'created_at' => '2027-02-01 12:00:00',
        ]];
        yield 'message' => ['bzowl_message', 'sender_id', [
            'subject' => 'Constraint test',
            'content' => 'Constraint test.',
            'sent_at' => '2027-02-01 12:00:00',
        ]];
        yield 'news' => ['bzowl_news', 'author_id', [
            'title' => 'Constraint test',
            'content' => '<p>Constraint test.</p>',
            'raw_content' => 'Constraint test.',
            'page' => 'news',
            'created_at' => '2027-02-01 12:00:00',
        ]];
    }

    private function userId(string $username): int
    {
        $user = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => $username]);
        self::assertNotNull($user, sprintf('The test database must contain the fixture persona "%s" (DefaultUsersStory).', $username));

        return (int) $user->id;
    }

    private function rowsWithKey(string $table, string $key): int
    {
        return (int) $this->connection->fetchOne(sprintf('SELECT COUNT(*) FROM %s WHERE submission_key = ?', $table), [$key]);
    }

    private function rowsOf(string $table, string $author, int $userId): int
    {
        return (int) $this->connection->fetchOne(sprintf('SELECT COUNT(*) FROM %s WHERE %s = ?', $table, $author), [$userId]);
    }
}
