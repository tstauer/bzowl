<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260918182715 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Baseline: full BZOWL schema rollup (replaces the incremental migrations that had no create-table base). Existing databases that already match this schema must mark it as executed once: doctrine:migrations:version --add --all';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE bzowl_cms_paths (id INT AUTO_INCREMENT NOT NULL, request_path VARCHAR(256) NOT NULL, title VARCHAR(256) NOT NULL, addon VARCHAR(256) NOT NULL, INDEX idx_request_path (request_path), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8');
        $this->addSql('CREATE TABLE bzowl_match (id INT AUTO_INCREMENT NOT NULL, timestamp DATETIME NOT NULL, duration VARCHAR(255) NOT NULL, last_modified_by INT DEFAULT NULL, INDEX IDX_AAACF31365CF370E (last_modified_by), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8');
        $this->addSql('CREATE TABLE bzowl_match_result (id INT AUTO_INCREMENT NOT NULL, score INT NOT NULL, team_color VARCHAR(20) DEFAULT NULL, old_rating INT NOT NULL, new_rating INT NOT NULL, match_id INT NOT NULL, team_id INT NOT NULL, INDEX IDX_B86840822ABEACD6 (match_id), INDEX IDX_B8684082296CD8AE (team_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8');
        $this->addSql('CREATE TABLE bzowl_match_result_participant (match_result_entity_id INT NOT NULL, user_entity_id INT NOT NULL, INDEX IDX_E21A177E8501BFB2 (match_result_entity_id), INDEX IDX_E21A177E81C5F0B9 (user_entity_id), PRIMARY KEY (match_result_entity_id, user_entity_id)) DEFAULT CHARACTER SET utf8');
        $this->addSql('CREATE TABLE bzowl_message (id INT AUTO_INCREMENT NOT NULL, subject VARCHAR(255) NOT NULL, content TEXT NOT NULL, sent_at DATETIME NOT NULL, sender_id INT DEFAULT NULL, parent_id INT DEFAULT NULL, INDEX IDX_659FC0C6F624B39D (sender_id), INDEX IDX_659FC0C6727ACA70 (parent_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8');
        $this->addSql('CREATE TABLE bzowl_message_addressed_teams (message_entity_id INT NOT NULL, team_entity_id INT NOT NULL, INDEX IDX_78797037EB9C7B6B (message_entity_id), INDEX IDX_78797037362063BA (team_entity_id), PRIMARY KEY (message_entity_id, team_entity_id)) DEFAULT CHARACTER SET utf8');
        $this->addSql('CREATE TABLE bzowl_message_addressed_users (message_entity_id INT NOT NULL, user_entity_id INT NOT NULL, INDEX IDX_FA38F786EB9C7B6B (message_entity_id), INDEX IDX_FA38F78681C5F0B9 (user_entity_id), PRIMARY KEY (message_entity_id, user_entity_id)) DEFAULT CHARACTER SET utf8');
        $this->addSql('CREATE TABLE bzowl_message_recipient (id INT AUTO_INCREMENT NOT NULL, folder VARCHAR(255) NOT NULL, status VARCHAR(255) NOT NULL, is_deleted TINYINT NOT NULL, message_id INT NOT NULL, user_id INT NOT NULL, INDEX IDX_C7D0E2E5537A1329 (message_id), INDEX IDX_C7D0E2E5A76ED395 (user_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8');
        $this->addSql('CREATE TABLE bzowl_news (id INT AUTO_INCREMENT NOT NULL, title VARCHAR(256) NOT NULL, author_override VARCHAR(255) DEFAULT NULL, content LONGTEXT NOT NULL, raw_content LONGTEXT NOT NULL, page VARCHAR(100) NOT NULL, created_at DATETIME NOT NULL, author_id INT DEFAULT NULL, INDEX IDX_8AF378B5F675F31B (author_id), INDEX idx_news_page (page), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8');
        $this->addSql('CREATE TABLE bzowl_server (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(100) NOT NULL, owner VARCHAR(180) NOT NULL, host VARCHAR(255) NOT NULL, port INT UNSIGNED DEFAULT 5154 NOT NULL, current_players INT UNSIGNED DEFAULT 0 NOT NULL, last_player_update DATETIME DEFAULT NULL, UNIQUE INDEX UNIQ_AE6997915E237E06 (name), UNIQUE INDEX UNIQ_AE699791CF2713FD43915DCC (host, port), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8');
        $this->addSql('CREATE TABLE bzowl_static_pages (id INT AUTO_INCREMENT NOT NULL, author INT NOT NULL, page VARCHAR(1000) NOT NULL, content LONGTEXT NOT NULL, raw_content LONGTEXT NOT NULL, last_modified DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, INDEX idx_page (page), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8');
        $this->addSql('CREATE TABLE bzowl_team (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(30) NOT NULL, score INT NOT NULL, logo_url VARCHAR(255) DEFAULT NULL, avatar_filename VARCHAR(255) DEFAULT NULL, description LONGTEXT NOT NULL, raw_description VARCHAR(5000) NOT NULL, is_publicly_joinable TINYINT NOT NULL, created DATETIME NOT NULL, is_deactivated TINYINT NOT NULL, owner_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_53C047FA5E237E06 (name), UNIQUE INDEX UNIQ_53C047FA7E3C61F9 (owner_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8');
        $this->addSql('CREATE TABLE bzowl_team_invitation (id INT AUTO_INCREMENT NOT NULL, token VARCHAR(64) NOT NULL, status VARCHAR(255) NOT NULL, created_at DATETIME NOT NULL, expires_at DATETIME NOT NULL, responded_at DATETIME DEFAULT NULL, team_id INT NOT NULL, invited_user_id INT NOT NULL, inviter_id INT NOT NULL, UNIQUE INDEX UNIQ_E63245865F37A13B (token), INDEX IDX_E6324586296CD8AE (team_id), INDEX IDX_E6324586C58DAD6E (invited_user_id), INDEX IDX_E6324586B79F4F04 (inviter_id), UNIQUE INDEX unique_team_user_invitation (team_id, invited_user_id, status), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8');
        $this->addSql('CREATE TABLE bzowl_user (id INT AUTO_INCREMENT NOT NULL, external_id VARCHAR(50) DEFAULT NULL, username VARCHAR(180) NOT NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, last_login_at DATETIME DEFAULT NULL, password VARCHAR(255) DEFAULT NULL, permissions JSON NOT NULL, roles JSON NOT NULL, status VARCHAR(255) NOT NULL, location VARCHAR(255) DEFAULT NULL, timezone VARCHAR(50) DEFAULT NULL, description LONGTEXT NOT NULL, admin_comments LONGTEXT NOT NULL, avatar_filename VARCHAR(255) DEFAULT NULL, team_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_1AB337ACF85E0677 (username), INDEX IDX_1AB337AC296CD8AE (team_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8');
        $this->addSql('CREATE TABLE messenger_messages (id BIGINT AUTO_INCREMENT NOT NULL, body LONGTEXT NOT NULL, headers LONGTEXT NOT NULL, queue_name VARCHAR(190) NOT NULL, created_at DATETIME NOT NULL, available_at DATETIME NOT NULL, delivered_at DATETIME DEFAULT NULL, INDEX IDX_75EA56E0FB7336F0E3BD61CE16BA31DBBF396750 (queue_name, available_at, delivered_at, id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8');
        $this->addSql('ALTER TABLE bzowl_match ADD CONSTRAINT FK_AAACF31365CF370E FOREIGN KEY (last_modified_by) REFERENCES bzowl_user (id)');
        $this->addSql('ALTER TABLE bzowl_match_result ADD CONSTRAINT FK_B86840822ABEACD6 FOREIGN KEY (match_id) REFERENCES bzowl_match (id)');
        $this->addSql('ALTER TABLE bzowl_match_result ADD CONSTRAINT FK_B8684082296CD8AE FOREIGN KEY (team_id) REFERENCES bzowl_team (id)');
        $this->addSql('ALTER TABLE bzowl_match_result_participant ADD CONSTRAINT FK_E21A177E8501BFB2 FOREIGN KEY (match_result_entity_id) REFERENCES bzowl_match_result (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE bzowl_match_result_participant ADD CONSTRAINT FK_E21A177E81C5F0B9 FOREIGN KEY (user_entity_id) REFERENCES bzowl_user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE bzowl_message ADD CONSTRAINT FK_659FC0C6F624B39D FOREIGN KEY (sender_id) REFERENCES bzowl_user (id)');
        $this->addSql('ALTER TABLE bzowl_message ADD CONSTRAINT FK_659FC0C6727ACA70 FOREIGN KEY (parent_id) REFERENCES bzowl_message (id)');
        $this->addSql('ALTER TABLE bzowl_message_addressed_teams ADD CONSTRAINT FK_78797037EB9C7B6B FOREIGN KEY (message_entity_id) REFERENCES bzowl_message (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE bzowl_message_addressed_teams ADD CONSTRAINT FK_78797037362063BA FOREIGN KEY (team_entity_id) REFERENCES bzowl_team (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE bzowl_message_addressed_users ADD CONSTRAINT FK_FA38F786EB9C7B6B FOREIGN KEY (message_entity_id) REFERENCES bzowl_message (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE bzowl_message_addressed_users ADD CONSTRAINT FK_FA38F78681C5F0B9 FOREIGN KEY (user_entity_id) REFERENCES bzowl_user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE bzowl_message_recipient ADD CONSTRAINT FK_C7D0E2E5537A1329 FOREIGN KEY (message_id) REFERENCES bzowl_message (id)');
        $this->addSql('ALTER TABLE bzowl_message_recipient ADD CONSTRAINT FK_C7D0E2E5A76ED395 FOREIGN KEY (user_id) REFERENCES bzowl_user (id)');
        $this->addSql('ALTER TABLE bzowl_news ADD CONSTRAINT FK_8AF378B5F675F31B FOREIGN KEY (author_id) REFERENCES bzowl_user (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE bzowl_team ADD CONSTRAINT FK_53C047FA7E3C61F9 FOREIGN KEY (owner_id) REFERENCES bzowl_user (id)');
        $this->addSql('ALTER TABLE bzowl_team_invitation ADD CONSTRAINT FK_E6324586296CD8AE FOREIGN KEY (team_id) REFERENCES bzowl_team (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE bzowl_team_invitation ADD CONSTRAINT FK_E6324586C58DAD6E FOREIGN KEY (invited_user_id) REFERENCES bzowl_user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE bzowl_team_invitation ADD CONSTRAINT FK_E6324586B79F4F04 FOREIGN KEY (inviter_id) REFERENCES bzowl_user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE bzowl_user ADD CONSTRAINT FK_1AB337AC296CD8AE FOREIGN KEY (team_id) REFERENCES bzowl_team (id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE bzowl_match DROP FOREIGN KEY FK_AAACF31365CF370E');
        $this->addSql('ALTER TABLE bzowl_match_result DROP FOREIGN KEY FK_B86840822ABEACD6');
        $this->addSql('ALTER TABLE bzowl_match_result DROP FOREIGN KEY FK_B8684082296CD8AE');
        $this->addSql('ALTER TABLE bzowl_match_result_participant DROP FOREIGN KEY FK_E21A177E8501BFB2');
        $this->addSql('ALTER TABLE bzowl_match_result_participant DROP FOREIGN KEY FK_E21A177E81C5F0B9');
        $this->addSql('ALTER TABLE bzowl_message DROP FOREIGN KEY FK_659FC0C6F624B39D');
        $this->addSql('ALTER TABLE bzowl_message DROP FOREIGN KEY FK_659FC0C6727ACA70');
        $this->addSql('ALTER TABLE bzowl_message_addressed_teams DROP FOREIGN KEY FK_78797037EB9C7B6B');
        $this->addSql('ALTER TABLE bzowl_message_addressed_teams DROP FOREIGN KEY FK_78797037362063BA');
        $this->addSql('ALTER TABLE bzowl_message_addressed_users DROP FOREIGN KEY FK_FA38F786EB9C7B6B');
        $this->addSql('ALTER TABLE bzowl_message_addressed_users DROP FOREIGN KEY FK_FA38F78681C5F0B9');
        $this->addSql('ALTER TABLE bzowl_message_recipient DROP FOREIGN KEY FK_C7D0E2E5537A1329');
        $this->addSql('ALTER TABLE bzowl_message_recipient DROP FOREIGN KEY FK_C7D0E2E5A76ED395');
        $this->addSql('ALTER TABLE bzowl_news DROP FOREIGN KEY FK_8AF378B5F675F31B');
        $this->addSql('ALTER TABLE bzowl_team DROP FOREIGN KEY FK_53C047FA7E3C61F9');
        $this->addSql('ALTER TABLE bzowl_team_invitation DROP FOREIGN KEY FK_E6324586296CD8AE');
        $this->addSql('ALTER TABLE bzowl_team_invitation DROP FOREIGN KEY FK_E6324586C58DAD6E');
        $this->addSql('ALTER TABLE bzowl_team_invitation DROP FOREIGN KEY FK_E6324586B79F4F04');
        $this->addSql('ALTER TABLE bzowl_user DROP FOREIGN KEY FK_1AB337AC296CD8AE');
        $this->addSql('DROP TABLE bzowl_cms_paths');
        $this->addSql('DROP TABLE bzowl_match');
        $this->addSql('DROP TABLE bzowl_match_result');
        $this->addSql('DROP TABLE bzowl_match_result_participant');
        $this->addSql('DROP TABLE bzowl_message');
        $this->addSql('DROP TABLE bzowl_message_addressed_teams');
        $this->addSql('DROP TABLE bzowl_message_addressed_users');
        $this->addSql('DROP TABLE bzowl_message_recipient');
        $this->addSql('DROP TABLE bzowl_news');
        $this->addSql('DROP TABLE bzowl_server');
        $this->addSql('DROP TABLE bzowl_static_pages');
        $this->addSql('DROP TABLE bzowl_team');
        $this->addSql('DROP TABLE bzowl_team_invitation');
        $this->addSql('DROP TABLE bzowl_user');
        $this->addSql('DROP TABLE messenger_messages');
    }
}
