<?php

declare(strict_types=1);

namespace Cms89\AiModeration\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Creates the AI moderation schema in one step on PostgreSQL and MySQL.
 *
 * SQLite installs reach the same schema through the earlier migrations, which only run
 * on SQLite. Later migrations of this plugin must run on every supported database.
 */
final class Version20261206120000 extends AbstractMigration
{
    private const POSTGRESQL = [
        'CREATE TABLE plugin_ai_comment_reviews (version INT DEFAULT 1 NOT NULL, generation VARCHAR(32) NOT NULL, comment_version INT NOT NULL, plugin_version INT NOT NULL, provider VARCHAR(20) NOT NULL, model VARCHAR(120) NOT NULL, body_hash VARCHAR(64) NOT NULL, state VARCHAR(20) NOT NULL, reason VARCHAR(500) NOT NULL, categories JSON NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, checked_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, comment_id VARCHAR(32) NOT NULL, PRIMARY KEY (comment_id))',
        'CREATE INDEX ai_review_state_updated ON plugin_ai_comment_reviews (state, updated_at, comment_id)',
    ];

    private const MYSQL = [
        'CREATE TABLE plugin_ai_comment_reviews (version INT DEFAULT 1 NOT NULL, generation VARCHAR(32) NOT NULL, comment_version INT NOT NULL, plugin_version INT NOT NULL, provider VARCHAR(20) NOT NULL, model VARCHAR(120) NOT NULL, body_hash VARCHAR(64) NOT NULL, state VARCHAR(20) NOT NULL, reason VARCHAR(500) NOT NULL, categories JSON NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, checked_at DATETIME DEFAULT NULL, comment_id VARCHAR(32) NOT NULL, INDEX ai_review_state_updated (state, updated_at, comment_id), PRIMARY KEY (comment_id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`',
    ];

    /** Dropped in this order, so no table goes before one that references it. */
    private const TABLES = [
        'plugin_ai_comment_reviews',
    ];

    public function getDescription(): string
    {
        return 'Create the AI moderation schema on PostgreSQL and MySQL';
    }

    public function up(Schema $schema): void
    {
        if ($this->platform instanceof SQLitePlatform) {
            return; // SQLite builds this schema through the earlier migrations.
        }
        $this->abortIf(!$this->platform instanceof PostgreSQLPlatform && !$this->platform instanceof AbstractMySQLPlatform, 'CMS89 supports SQLite, PostgreSQL and MySQL.');

        foreach ($this->platform instanceof PostgreSQLPlatform ? self::POSTGRESQL : self::MYSQL as $sql) {
            $this->addSql($sql);
        }
    }

    public function down(Schema $schema): void
    {
        if ($this->platform instanceof SQLitePlatform) {
            return; // SQLite removes this schema through the earlier migrations.
        }

        foreach (self::TABLES as $table) {
            $this->addSql('DROP TABLE '.$table);
        }
    }

    public function isTransactional(): bool
    {
        // MySQL commits after every DDL statement, so a surrounding transaction cannot roll it back.
        return !$this->platform instanceof AbstractMySQLPlatform;
    }
}
