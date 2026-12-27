<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227210000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'One name of a map can count as another';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE bzowl_map_alias (id INT AUTO_INCREMENT NOT NULL, alias VARCHAR(100) NOT NULL, alias_key VARCHAR(64) NOT NULL, name VARCHAR(100) NOT NULL, UNIQUE INDEX UNIQ_E9201037AF1E1624 (alias_key), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE bzowl_map_alias');
    }
}
