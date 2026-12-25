<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261225200000 extends AbstractMigration
{
    private const string UTF8MB4 = 'CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci';

    /** The last two store emoji already, but MySQL refuses to compare their collation with the others'. */
    private const array TABLES = [
        'bzowl_cms_paths',
        'bzowl_match',
        'bzowl_match_participation',
        'bzowl_match_report',
        'bzowl_match_result',
        'bzowl_message_addressed_teams',
        'bzowl_message_addressed_users',
        'bzowl_message_recipient',
        'bzowl_news',
        'bzowl_server',
        'bzowl_server_api_token',
        'bzowl_team',
        'bzowl_team_invitation',
        'bzowl_user',
        'bzowl_user_presence',
        'messenger_messages',
        'bzowl_static_page_version',
        'bzowl_user_ban',
    ];

    public function getDescription(): string
    {
        return 'Every text may hold an emoji: messages, news, comments, and the rest';
    }

    public function up(Schema $schema): void
    {
        foreach (self::TABLES as $table) {
            $this->addSql("ALTER TABLE $table CONVERT TO " . self::UTF8MB4);
        }
        // Column by column: CONVERT would make "content" and "kinds" larger types.
        $this->addSql('ALTER TABLE bzowl_message DEFAULT ' . self::UTF8MB4 . ', MODIFY subject VARCHAR(255) ' . self::UTF8MB4 . ' NOT NULL, MODIFY content TEXT ' . self::UTF8MB4 . ' NOT NULL, MODIFY submission_key VARCHAR(32) ' . self::UTF8MB4 . ' DEFAULT NULL');
        $this->addSql('ALTER TABLE bzowl_user_email DEFAULT ' . self::UTF8MB4 . ', MODIFY address VARCHAR(254) ' . self::UTF8MB4 . ' DEFAULT NULL, MODIFY pending_address VARCHAR(254) ' . self::UTF8MB4 . ' DEFAULT NULL, MODIFY kinds TINYTEXT ' . self::UTF8MB4 . ' NOT NULL');
        // "page" keeps utf8mb3: its index would get longer than MySQL allows.
        $this->addSql('ALTER TABLE bzowl_static_pages DEFAULT ' . self::UTF8MB4 . ', MODIFY content LONGTEXT ' . self::UTF8MB4 . ' NOT NULL, MODIFY raw_content LONGTEXT ' . self::UTF8MB4 . ' NOT NULL');
    }

    public function down(Schema $schema): void
    {
        // Everything keeps utf8mb4: going back would fail on the first emoji.
    }
}
