<?php

namespace ControleOnline\Entity;

use ApiPlatform\Doctrine\Orm\Filter\DateFilter;
use ApiPlatform\Doctrine\Orm\Filter\OrderFilter;
use ApiPlatform\Doctrine\Orm\Filter\SearchFilter;
use ApiPlatform\Metadata\ApiFilter;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ControleOnline\Controller\SyncHealthMetricsAction;
use ControleOnline\Repository\HealthMetricRepository;
use ControleOnline\Service\HealthClock;
use ControleOnline\State\HealthMetricCreateProcessor;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * One measurement of the authenticated person. Unit is fixed by HealthMetricCatalog.
 * Idempotent sync key: (people, type, externalId).
 */
#[ORM\Table(name: 'health_metric')]
#[ORM\UniqueConstraint(name: 'health_metric_external_idx', columns: ['people_id', 'type', 'external_id'])]
#[ORM\Index(name: 'health_metric_people_type_at_idx', columns: ['people_id', 'type', 'measured_at'])]
#[ORM\Index(name: 'IDX_HEALTH_METRIC_DEVICE', columns: ['device_id'])]
#[ORM\Entity(repositoryClass: HealthMetricRepository::class)]
#[ApiResource(
    normalizationContext: ['groups' => ['health_metric:read']],
    denormalizationContext: ['groups' => ['health_metric:write']],
    security: "is_granted('IS_AUTHENTICATED_FULLY')",
    order: ['measuredAt' => 'DESC'],
    paginationMaximumItemsPerPage: 500,
    operations: [
        new Get(security: "is_granted('IS_AUTHENTICATED_FULLY')"),
        new GetCollection(security: "is_granted('IS_AUTHENTICATED_FULLY')"),
        new Post(security: "is_granted('IS_AUTHENTICATED_FULLY')", processor: HealthMetricCreateProcessor::class),
        new Post(
            uriTemplate: '/health_metrics/sync',
            controller: SyncHealthMetricsAction::class,
            deserialize: false,
            read: false,
            write: false,
            security: "is_granted('IS_AUTHENTICATED_FULLY')",
            name: 'sync_health_metrics'
        ),
        new Delete(security: "is_granted('IS_AUTHENTICATED_FULLY')"),
    ]
)]
class HealthMetric
{
    #[ORM\Column(name: 'id', type: 'integer', nullable: false)]
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[Groups(['health_metric:read'])]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: People::class)]
    #[ORM\JoinColumn(name: 'people_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private ?People $people = null;

    // Not named "device": ExtraDataService fills any setDevice() with the request's app Device.
    #[ORM\ManyToOne(targetEntity: HealthDevice::class)]
    #[ORM\JoinColumn(name: 'device_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    #[ApiFilter(SearchFilter::class, properties: ['healthDevice' => 'exact'])]
    #[Groups(['health_metric:read', 'health_metric:write'])]
    private ?HealthDevice $healthDevice = null;

    #[ORM\Column(name: 'type', type: 'string', length: 40, nullable: false)]
    #[ApiFilter(SearchFilter::class, properties: ['type' => 'exact'])]
    #[Groups(['health_metric:read', 'health_metric:write'])]
    private string $type = '';

    #[ORM\Column(name: 'value', type: 'float', nullable: false)]
    #[Groups(['health_metric:read', 'health_metric:write'])]
    private float $value = 0.0;

    #[ORM\Column(name: 'unit', type: 'string', length: 16, nullable: false)]
    #[Groups(['health_metric:read'])]
    private string $unit = '';

    #[ORM\Column(name: 'measured_at', type: 'datetime_immutable', nullable: false)]
    #[ApiFilter(DateFilter::class, properties: ['measuredAt'])]
    #[ApiFilter(OrderFilter::class, properties: ['measuredAt' => 'DESC'])]
    #[Groups(['health_metric:read', 'health_metric:write'])]
    private \DateTimeImmutable $measuredAt;

    #[ORM\Column(name: 'end_at', type: 'datetime_immutable', nullable: true)]
    #[Groups(['health_metric:read', 'health_metric:write'])]
    private ?\DateTimeImmutable $endAt = null;

    #[ORM\Column(name: 'source', type: 'string', length: 32, nullable: false)]
    #[ApiFilter(SearchFilter::class, properties: ['source' => 'exact'])]
    #[Groups(['health_metric:read'])]
    private string $source = 'manual';

    #[ORM\Column(name: 'external_id', type: 'string', length: 191, nullable: true, options: ['collation' => 'utf8mb4_bin'])]
    #[Groups(['health_metric:read'])]
    private ?string $externalId = null;

    #[ORM\Column(name: 'creation_date', type: 'datetime_immutable', nullable: false)]
    #[Groups(['health_metric:read'])]
    private \DateTimeImmutable $creationDate;

    public function __construct()
    {
        $this->creationDate = HealthClock::toStorage(new \DateTimeImmutable());
        $this->measuredAt = $this->creationDate;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPeople(): ?People
    {
        return $this->people;
    }

    public function setPeople(People $people): self
    {
        $this->people = $people;

        return $this;
    }

    public function getHealthDevice(): ?HealthDevice
    {
        return $this->healthDevice;
    }

    public function setHealthDevice(?HealthDevice $healthDevice): self
    {
        $this->healthDevice = $healthDevice;

        return $this;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function setType(string $type): self
    {
        $this->type = $type;

        return $this;
    }

    public function getValue(): float
    {
        return $this->value;
    }

    public function setValue(float $value): self
    {
        $this->value = $value;

        return $this;
    }

    public function getUnit(): string
    {
        return $this->unit;
    }

    public function setUnit(string $unit): self
    {
        $this->unit = $unit;

        return $this;
    }

    public function getMeasuredAt(): \DateTimeImmutable
    {
        return HealthClock::fromStorage($this->measuredAt);
    }

    public function setMeasuredAt(\DateTimeImmutable $measuredAt): self
    {
        $this->measuredAt = HealthClock::toStorage($measuredAt);

        return $this;
    }

    public function getEndAt(): ?\DateTimeImmutable
    {
        return $this->endAt === null ? null : HealthClock::fromStorage($this->endAt);
    }

    public function setEndAt(?\DateTimeImmutable $endAt): self
    {
        $this->endAt = $endAt === null ? null : HealthClock::toStorage($endAt);

        return $this;
    }

    public function getSource(): string
    {
        return $this->source;
    }

    public function setSource(string $source): self
    {
        $this->source = $source;

        return $this;
    }

    public function getExternalId(): ?string
    {
        return $this->externalId;
    }

    public function setExternalId(?string $externalId): self
    {
        $this->externalId = $externalId;

        return $this;
    }

    public function getCreationDate(): \DateTimeImmutable
    {
        return HealthClock::fromStorage($this->creationDate);
    }
}
