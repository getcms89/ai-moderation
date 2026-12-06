<?php

declare(strict_types=1);

namespace Cms89\AiModeration\Migrations;

use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261107091502 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Store AI comment assessments independently of comment publication status.';
    }

    public function up(Schema $schema): void
    {
        if (!$this->platform instanceof SQLitePlatform) {
            return; // Other databases get this schema from the baseline migration.
        }
        $this->addSql('CREATE TABLE plugin_ai_comment_reviews (version INTEGER DEFAULT 1 NOT NULL, generation VARCHAR(32) NOT NULL, comment_version INTEGER NOT NULL, plugin_version INTEGER NOT NULL, provider VARCHAR(20) NOT NULL, model VARCHAR(120) NOT NULL, body_hash VARCHAR(64) NOT NULL, state VARCHAR(20) NOT NULL, reason VARCHAR(500) NOT NULL, categories CLOB NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, checked_at DATETIME DEFAULT NULL, comment_id VARCHAR(32) NOT NULL, PRIMARY KEY (comment_id))');
        $this->addSql('CREATE INDEX ai_review_state_updated ON plugin_ai_comment_reviews (state, updated_at, comment_id)');
    }

    public function down(Schema $schema): void
    {
        if (!$this->platform instanceof SQLitePlatform) {
            return; // Other databases get this schema from the baseline migration.
        }
        $this->abortIf(0 < (int) $this->connection->fetchOne('SELECT COUNT(*) FROM plugin_ai_comment_reviews'), 'AI review history must be archived before removing its schema.');
        $this->addSql('DROP TABLE plugin_ai_comment_reviews');
    }
}
