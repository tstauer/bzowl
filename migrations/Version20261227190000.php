<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227190000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'A match knows its map';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE bzowl_match ADD map VARCHAR(100) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE bzowl_match DROP map');
    }
}
