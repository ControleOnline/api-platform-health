<?php

namespace ControleOnline\Entity;

use ControleOnline\Repository\HealthDeviceReportRepository;
use ControleOnline\Service\HealthClock;
use Doctrine\ORM\Mapping as ORM;

/**
 * What a device answered over Bluetooth, kept to find out its protocol. The frames may carry heart rate, so it is
 * health data. Write only: created by POST /health_device_reports and never returned by the API.
 */
#[ORM\Table(name: 'health_device_report')]
#[ORM\Index(name: 'health_device_report_people_idx', columns: ['people_id', 'id'])]
#[ORM\Entity(repositoryClass: HealthDeviceReportRepository::class)]
class HealthDeviceReport
{
    #[ORM\Column(name: 'id', type: 'integer', nullable: false)]
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    private ?int $id = null;

    #[ORM\Column(name: 'creation_date', type: 'datetime_immutable', nullable: false)]
    private \DateTimeImmutable $creationDate;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: People::class)]
        #[ORM\JoinColumn(name: 'people_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
        private People $people,
        #[ORM\Column(name: 'identifier', type: 'string', length: 191, nullable: false, options: ['collation' => 'utf8mb4_bin'])]
        private string $identifier,
        #[ORM\Column(name: 'app_version', type: 'string', length: 40, nullable: false)]
        private string $appVersion,
        #[ORM\Column(name: 'report', type: 'text', length: 16777215, nullable: false)]
        private string $report,
        #[ORM\Column(name: 'name', type: 'string', length: 120, nullable: true)]
        private ?string $name = null,
        #[ORM\Column(name: 'model', type: 'string', length: 80, nullable: true)]
        private ?string $model = null,
        #[ORM\Column(name: 'firmware', type: 'string', length: 80, nullable: true)]
        private ?string $firmware = null,
        #[ORM\Column(name: 'handler', type: 'string', length: 64, nullable: true)]
        private ?string $handler = null,
    ) {
        $this->creationDate = HealthClock::toStorage(new \DateTimeImmutable());
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPeople(): People
    {
        return $this->people;
    }

    public function getIdentifier(): string
    {
        return $this->identifier;
    }

    public function getAppVersion(): string
    {
        return $this->appVersion;
    }

    /** JSON object, as text. */
    public function getReport(): string
    {
        return $this->report;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function getModel(): ?string
    {
        return $this->model;
    }

    public function getFirmware(): ?string
    {
        return $this->firmware;
    }

    public function getHandler(): ?string
    {
        return $this->handler;
    }

    public function getCreationDate(): \DateTimeImmutable
    {
        return HealthClock::fromStorage($this->creationDate);
    }
}
