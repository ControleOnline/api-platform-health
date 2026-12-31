<?php

declare(strict_types=1);

namespace DoctrineMigrations\Health;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Creates tables only. Runs on every tenant database, so each statement is atomic and
 * repeatable: a run interrupted halfway can simply run again.
 */
final class Version20261231090000 extends AbstractMigration
{
    private const OPTIONS = 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE = InnoDB';

    public function getDescription(): string
    {
        return 'Create health_device, health_metric and health_goal (ControleOnline/app-community#2442)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE IF NOT EXISTS health_device (
            id INT AUTO_INCREMENT NOT NULL,
            people_id INT NOT NULL,
            provider VARCHAR(32) NOT NULL,
            kind VARCHAR(32) NOT NULL,
            identifier VARCHAR(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
            name VARCHAR(120) DEFAULT NULL,
            brand VARCHAR(80) DEFAULT NULL,
            model VARCHAR(80) DEFAULT NULL,
            handler VARCHAR(64) DEFAULT NULL,
            active TINYINT(1) DEFAULT 1 NOT NULL,
            last_sync_at DATETIME DEFAULT NULL,
            creation_date DATETIME NOT NULL,
            UNIQUE INDEX health_device_identity_idx (people_id, provider, identifier),
            PRIMARY KEY (id),
            CONSTRAINT FK_HEALTH_DEVICE_PEOPLE FOREIGN KEY (people_id) REFERENCES people (id) ON DELETE CASCADE
        ) ' . self::OPTIONS);

        $this->addSql('CREATE TABLE IF NOT EXISTS health_metric (
            id INT AUTO_INCREMENT NOT NULL,
            people_id INT NOT NULL,
            device_id INT DEFAULT NULL,
            type VARCHAR(40) NOT NULL,
            value DOUBLE PRECISION NOT NULL,
            unit VARCHAR(16) NOT NULL,
            measured_at DATETIME NOT NULL,
            end_at DATETIME DEFAULT NULL,
            source VARCHAR(32) NOT NULL,
            external_id VARCHAR(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL,
            creation_date DATETIME NOT NULL,
            UNIQUE INDEX health_metric_external_idx (people_id, type, external_id),
            INDEX health_metric_people_type_at_idx (people_id, type, measured_at),
            INDEX IDX_HEALTH_METRIC_DEVICE (device_id),
            PRIMARY KEY (id),
            CONSTRAINT FK_HEALTH_METRIC_PEOPLE FOREIGN KEY (people_id) REFERENCES people (id) ON DELETE CASCADE,
            CONSTRAINT FK_HEALTH_METRIC_DEVICE FOREIGN KEY (device_id) REFERENCES health_device (id) ON DELETE SET NULL
        ) ' . self::OPTIONS);

        $this->addSql('CREATE TABLE IF NOT EXISTS health_goal (
            id INT AUTO_INCREMENT NOT NULL,
            people_id INT NOT NULL,
            weight DOUBLE PRECISION DEFAULT NULL,
            steps INT DEFAULT NULL,
            calories INT DEFAULT NULL,
            UNIQUE INDEX health_goal_people_idx (people_id),
            PRIMARY KEY (id),
            CONSTRAINT FK_HEALTH_GOAL_PEOPLE FOREIGN KEY (people_id) REFERENCES people (id) ON DELETE CASCADE
        ) ' . self::OPTIONS);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS health_goal');
        $this->addSql('DROP TABLE IF EXISTS health_metric');
        $this->addSql('DROP TABLE IF EXISTS health_device');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
