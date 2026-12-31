<?php

namespace ControleOnline\Entity;

use ApiPlatform\Doctrine\Orm\Filter\OrderFilter;
use ApiPlatform\Doctrine\Orm\Filter\SearchFilter;
use ApiPlatform\Metadata\ApiFilter;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Put;
use ControleOnline\Repository\HealthDeviceRepository;
use ControleOnline\Service\HealthClock;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * Devices are created only through /health_metrics/sync (upsert by people + provider + identifier).
 * Rows are always scoped to the authenticated person by HealthSecurityExtension.
 */
#[ORM\Table(name: 'health_device')]
#[ORM\UniqueConstraint(name: 'health_device_identity_idx', columns: ['people_id', 'provider', 'identifier'])]
#[ORM\Entity(repositoryClass: HealthDeviceRepository::class)]
#[ApiResource(
    normalizationContext: ['groups' => ['health_device:read']],
    denormalizationContext: ['groups' => ['health_device:write']],
    security: "is_granted('IS_AUTHENTICATED_FULLY')",
    operations: [
        new Get(security: "is_granted('IS_AUTHENTICATED_FULLY')"),
        new GetCollection(security: "is_granted('IS_AUTHENTICATED_FULLY')"),
        new Put(security: "is_granted('IS_AUTHENTICATED_FULLY')"),
        new Delete(security: "is_granted('IS_AUTHENTICATED_FULLY')"),
    ]
)]
class HealthDevice
{
    public const PROVIDERS = ['health_connect', 'ble', 'csv', 'manual'];
    public const KINDS = ['scale', 'watch', 'band', 'phone', 'other'];

    #[ORM\Column(name: 'id', type: 'integer', nullable: false)]
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[Groups(['health_device:read'])]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: People::class)]
    #[ORM\JoinColumn(name: 'people_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private ?People $people = null;

    #[ORM\Column(name: 'provider', type: 'string', length: 32, nullable: false)]
    #[ApiFilter(SearchFilter::class, properties: ['provider' => 'exact'])]
    #[Groups(['health_device:read'])]
    private string $provider = 'manual';

    #[ORM\Column(name: 'kind', type: 'string', length: 32, nullable: false)]
    #[ApiFilter(SearchFilter::class, properties: ['kind' => 'exact'])]
    #[Groups(['health_device:read'])]
    private string $kind = 'other';

    #[ORM\Column(name: 'identifier', type: 'string', length: 191, nullable: false, options: ['collation' => 'utf8mb4_bin'])]
    #[Groups(['health_device:read'])]
    private string $identifier = '';

    #[ORM\Column(name: 'name', type: 'string', length: 120, nullable: true)]
    #[Groups(['health_device:read', 'health_device:write'])]
    private ?string $name = null;

    #[ORM\Column(name: 'brand', type: 'string', length: 80, nullable: true)]
    #[Groups(['health_device:read'])]
    private ?string $brand = null;

    #[ORM\Column(name: 'model', type: 'string', length: 80, nullable: true)]
    #[Groups(['health_device:read'])]
    private ?string $model = null;

    #[ORM\Column(name: 'handler', type: 'string', length: 64, nullable: true)]
    #[Groups(['health_device:read'])]
    private ?string $handler = null;

    #[ORM\Column(name: 'active', type: 'boolean', nullable: false, options: ['default' => true])]
    #[ApiFilter(SearchFilter::class, properties: ['active' => 'exact'])]
    #[Groups(['health_device:read', 'health_device:write'])]
    private bool $active = true;

    #[ORM\Column(name: 'last_sync_at', type: 'datetime_immutable', nullable: true)]
    #[ApiFilter(OrderFilter::class, properties: ['lastSyncAt' => 'DESC'])]
    #[Groups(['health_device:read'])]
    private ?\DateTimeImmutable $lastSyncAt = null;

    #[ORM\Column(name: 'creation_date', type: 'datetime_immutable', nullable: false)]
    #[Groups(['health_device:read'])]
    private \DateTimeImmutable $creationDate;

    public function __construct()
    {
        $this->creationDate = HealthClock::toStorage(new \DateTimeImmutable());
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

    public function getProvider(): string
    {
        return $this->provider;
    }

    public function setProvider(string $provider): self
    {
        $this->provider = $provider;

        return $this;
    }

    public function getKind(): string
    {
        return $this->kind;
    }

    public function setKind(string $kind): self
    {
        $this->kind = $kind;

        return $this;
    }

    public function getIdentifier(): string
    {
        return $this->identifier;
    }

    public function setIdentifier(string $identifier): self
    {
        $this->identifier = $identifier;

        return $this;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(?string $name): self
    {
        $this->name = $name === null ? null : mb_substr(trim($name), 0, 120);

        return $this;
    }

    public function getBrand(): ?string
    {
        return $this->brand;
    }

    public function setBrand(?string $brand): self
    {
        $this->brand = $brand;

        return $this;
    }

    public function getModel(): ?string
    {
        return $this->model;
    }

    public function setModel(?string $model): self
    {
        $this->model = $model;

        return $this;
    }

    public function getHandler(): ?string
    {
        return $this->handler;
    }

    public function setHandler(?string $handler): self
    {
        $this->handler = $handler;

        return $this;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): self
    {
        $this->active = $active;

        return $this;
    }

    public function getLastSyncAt(): ?\DateTimeImmutable
    {
        return $this->lastSyncAt === null ? null : HealthClock::fromStorage($this->lastSyncAt);
    }

    public function setLastSyncAt(?\DateTimeImmutable $lastSyncAt): self
    {
        $this->lastSyncAt = $lastSyncAt === null ? null : HealthClock::toStorage($lastSyncAt);

        return $this;
    }

    public function getCreationDate(): \DateTimeImmutable
    {
        return HealthClock::fromStorage($this->creationDate);
    }
}
