<?php

declare(strict_types=1);

namespace DoctrineMigrations\Health;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Creates a table only, repeatable like the first one.
 */
final class Version20261231230000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create health_device_report (ControleOnline/app-community#2492)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE IF NOT EXISTS health_device_report (
            id INT AUTO_INCREMENT NOT NULL,
            people_id INT NOT NULL,
            identifier VARCHAR(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
            name VARCHAR(120) DEFAULT NULL,
            model VARCHAR(80) DEFAULT NULL,
            firmware VARCHAR(80) DEFAULT NULL,
            handler VARCHAR(64) DEFAULT NULL,
            app_version VARCHAR(40) NOT NULL,
            report MEDIUMTEXT NOT NULL,
            creation_date DATETIME NOT NULL,
            INDEX health_device_report_people_idx (people_id, id),
            PRIMARY KEY (id),
            CONSTRAINT FK_HEALTH_DEVICE_REPORT_PEOPLE FOREIGN KEY (people_id) REFERENCES people (id) ON DELETE CASCADE
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE = InnoDB');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS health_device_report');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
