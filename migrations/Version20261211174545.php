<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261211174545 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Keep who plays on each tracked server, by callsign, for "Online now"';
    }

    public function up(Schema $schema): void
    {
        // MySQL gives a JSON column no literal default: add it empty, fill it, then require it.
        $this->addSql('ALTER TABLE bzowl_server ADD current_callsigns JSON DEFAULT NULL');
        $this->addSql("UPDATE bzowl_server SET current_callsigns = JSON_ARRAY()");
        $this->addSql('ALTER TABLE bzowl_server MODIFY current_callsigns JSON NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE bzowl_server DROP current_callsigns');
    }
}
