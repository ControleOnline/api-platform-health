<?php

declare(strict_types=1);

namespace DoctrineMigrations\Health;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261230200000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create health_device and health_metric tables (ControleOnline/app-community#2442)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE health_device (
            id INT AUTO_INCREMENT NOT NULL,
            people_id INT NOT NULL,
            provider VARCHAR(32) NOT NULL,
            kind VARCHAR(32) NOT NULL,
            identifier VARCHAR(191) NOT NULL,
            name VARCHAR(120) DEFAULT NULL,
            brand VARCHAR(80) DEFAULT NULL,
            model VARCHAR(80) DEFAULT NULL,
            handler VARCHAR(64) DEFAULT NULL,
            active TINYINT(1) DEFAULT 1 NOT NULL,
            last_sync_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\',
            creation_date DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\',
            UNIQUE INDEX health_device_identity_idx (people_id, provider, identifier),
            PRIMARY KEY(id)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');

        $this->addSql('CREATE TABLE health_metric (
            id INT AUTO_INCREMENT NOT NULL,
            people_id INT NOT NULL,
            device_id INT DEFAULT NULL,
            type VARCHAR(40) NOT NULL,
            value DOUBLE PRECISION NOT NULL,
            unit VARCHAR(16) NOT NULL,
            measured_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\',
            end_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\',
            source VARCHAR(32) NOT NULL,
            external_id VARCHAR(191) DEFAULT NULL,
            creation_date DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\',
            UNIQUE INDEX health_metric_external_idx (people_id, type, external_id),
            INDEX health_metric_people_type_at_idx (people_id, type, measured_at),
            INDEX IDX_HEALTH_METRIC_DEVICE (device_id),
            PRIMARY KEY(id)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');

        $this->addSql('ALTER TABLE health_device ADD CONSTRAINT FK_HEALTH_DEVICE_PEOPLE FOREIGN KEY (people_id) REFERENCES people (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE health_metric ADD CONSTRAINT FK_HEALTH_METRIC_PEOPLE FOREIGN KEY (people_id) REFERENCES people (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE health_metric ADD CONSTRAINT FK_HEALTH_METRIC_DEVICE FOREIGN KEY (device_id) REFERENCES health_device (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE health_metric DROP FOREIGN KEY FK_HEALTH_METRIC_DEVICE');
        $this->addSql('ALTER TABLE health_metric DROP FOREIGN KEY FK_HEALTH_METRIC_PEOPLE');
        $this->addSql('ALTER TABLE health_device DROP FOREIGN KEY FK_HEALTH_DEVICE_PEOPLE');
        $this->addSql('DROP TABLE health_metric');
        $this->addSql('DROP TABLE health_device');
    }
}
