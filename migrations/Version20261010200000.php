<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261010200000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Match API for game servers: one token per server, and a receipt per reported match';
    }

    /**
     * Two new tables, no change to an existing one: pages that knew nothing of
     * the match API keep working before this migration has run.
     *
     * A receipt outlives its match (ON DELETE SET NULL): a report that a game
     * server sends again after an admin deleted the match must not bring the
     * match back. A token goes with its server (ON DELETE CASCADE).
     */
    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE bzowl_match_report (id INT AUTO_INCREMENT NOT NULL, report_id VARCHAR(36) NOT NULL, content_hash VARCHAR(64) NOT NULL, sender_address VARCHAR(45) DEFAULT NULL, map VARCHAR(100) DEFAULT NULL, recording VARCHAR(255) DEFAULT NULL, received_at DATETIME NOT NULL, match_id INT DEFAULT NULL, server_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_6F2DF6154BD2A4C0 (report_id), UNIQUE INDEX UNIQ_6F2DF6152ABEACD6 (match_id), INDEX IDX_6F2DF6151844E6B7 (server_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8');
        $this->addSql('CREATE TABLE bzowl_server_api_token (id INT AUTO_INCREMENT NOT NULL, token_hash VARCHAR(64) NOT NULL, created_at DATETIME NOT NULL, server_id INT NOT NULL, UNIQUE INDEX UNIQ_6E938B75B3BC57DA (token_hash), UNIQUE INDEX UNIQ_6E938B751844E6B7 (server_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8');
        $this->addSql('ALTER TABLE bzowl_match_report ADD CONSTRAINT FK_6F2DF6152ABEACD6 FOREIGN KEY (match_id) REFERENCES bzowl_match (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE bzowl_match_report ADD CONSTRAINT FK_6F2DF6151844E6B7 FOREIGN KEY (server_id) REFERENCES bzowl_server (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE bzowl_server_api_token ADD CONSTRAINT FK_6E938B751844E6B7 FOREIGN KEY (server_id) REFERENCES bzowl_server (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE bzowl_match_report DROP FOREIGN KEY FK_6F2DF6152ABEACD6');
        $this->addSql('ALTER TABLE bzowl_match_report DROP FOREIGN KEY FK_6F2DF6151844E6B7');
        $this->addSql('ALTER TABLE bzowl_server_api_token DROP FOREIGN KEY FK_6E938B751844E6B7');
        $this->addSql('DROP TABLE bzowl_match_report');
        $this->addSql('DROP TABLE bzowl_server_api_token');
    }
}
