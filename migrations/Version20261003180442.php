<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261003180442 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Make bzowl_match.created_at required; legacy matches without an entry time get the end of the match';
    }

    /**
     * bz-owl never stored when a match was entered, so the end of the match is the
     * closest time we know. The end is worked out in PHP: Doctrine stores the
     * duration as text such as "+P00Y00M00DT00H30M00S", which MySQL cannot add to
     * a date. Every write goes through addSql(), so "--dry-run" and "--write-sql"
     * change nothing.
     */
    public function up(Schema $schema): void
    {
        // On an empty database ("--write-sql" or "--dry-run" from scratch) the table
        // does not exist yet, and there is nothing to fill in.
        if ($this->sm->tablesExist(['bzowl_match'])) {
            $dateTime = Type::getType(Types::DATETIME_UTC_IMMUTABLE);
            $interval = Type::getType(Types::DATEINTERVAL);
            $rows = $this->connection->fetchAllAssociative('SELECT id, timestamp, duration FROM bzowl_match WHERE created_at IS NULL');
            foreach ($rows as $row) {
                $end = $dateTime->convertToPHPValue($row['timestamp'], $this->platform)
                    ->add($interval->convertToPHPValue($row['duration'], $this->platform));
                $this->addSql(
                    'UPDATE bzowl_match SET created_at = ? WHERE id = ?',
                    [$end, $row['id']],
                    [Types::DATETIME_UTC_IMMUTABLE, Types::INTEGER],
                );
            }
        }

        $this->addSql('ALTER TABLE bzowl_match MODIFY created_at DATETIME NOT NULL');
    }

    /**
     * The filled-in times stay: afterwards they cannot be told apart from times
     * that were really recorded.
     */
    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE bzowl_match MODIFY created_at DATETIME DEFAULT NULL');
    }
}
