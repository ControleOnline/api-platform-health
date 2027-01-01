<?php

namespace ControleOnline\Tests\Service;

use ControleOnline\Entity\HealthDevice;
use ControleOnline\Entity\HealthMetric;
use ControleOnline\Entity\People;
use ControleOnline\Repository\HealthMetricRepository;
use ControleOnline\Service\HealthCurrentPeople;
use ControleOnline\Service\HealthDeviceUpsertService;
use ControleOnline\Service\HealthSyncService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

class HealthSyncServiceTest extends TestCase
{
    private People $people;
    private array $persisted = [];

    protected function setUp(): void
    {
        $this->people = new People();
        $this->persisted = [];
    }

    public function testCreatesMetricsWithCatalogUnitAndDeviceSource(): void
    {
        $device = (new HealthDevice())->setPeople($this->people)->setProvider('ble')->setIdentifier('AA:BB');
        $service = $this->service([], $device);

        $result = $service->sync([
            'device' => ['provider' => 'ble', 'identifier' => 'AA:BB'],
            'metrics' => [
                ['type' => 'weight', 'value' => 82.4, 'measuredAt' => '2026-12-30T08:00:00-03:00', 'externalId' => 'w1'],
                ['type' => 'body_fat', 'value' => '21.5', 'measuredAt' => '2026-12-30T08:00:00-03:00', 'externalId' => 'f1'],
            ],
        ]);

        self::assertSame(2, $result['created']);
        self::assertSame(0, $result['updated']);
        self::assertSame([], $result['errors']);
        self::assertCount(2, $this->persisted);
        self::assertSame('kg', $this->persisted[0]->getUnit());
        self::assertSame('ble', $this->persisted[0]->getSource());
        self::assertSame($device, $this->persisted[1]->getHealthDevice());
        self::assertSame($this->people, $this->persisted[1]->getPeople());
    }

    public function testUpdatesExistingMetricInsteadOfDuplicating(): void
    {
        $existing = (new HealthMetric())->setPeople($this->people)->setType('weight')->setExternalId('w1')->setValue(80.0);
        $service = $this->service(['weight|w1' => $existing]);

        $result = $service->sync(['metrics' => [
            ['type' => 'weight', 'value' => 81, 'measuredAt' => '2026-12-29T08:00:00Z', 'externalId' => 'w1'],
        ]]);

        self::assertSame(['created' => 0, 'updated' => 1], array_intersect_key($result, ['created' => 0, 'updated' => 0]));
        self::assertSame([], $this->persisted);
        self::assertSame(81.0, $existing->getValue());
        self::assertSame('manual', $existing->getSource());
    }

    public function testSameKeyTwiceInOneBatchIsPersistedOnce(): void
    {
        $result = $this->service([])->sync(['metrics' => [
            ['type' => 'steps', 'value' => 100, 'measuredAt' => '2026-12-30T10:00:00Z', 'externalId' => 's1'],
            ['type' => 'steps', 'value' => 120, 'measuredAt' => '2026-12-30T10:00:00Z', 'externalId' => 's1'],
        ]]);

        self::assertSame(1, $result['created']);
        self::assertSame(1, $result['updated']);
        self::assertCount(1, $this->persisted);
        self::assertSame(120.0, $this->persisted[0]->getValue());
    }

    public function testInvalidItemsAreReportedWithoutStoppingTheBatch(): void
    {
        $result = $this->service([])->sync(['metrics' => [
            ['type' => 'mood', 'value' => 1, 'measuredAt' => '2026-12-30T10:00:00Z', 'externalId' => 'x'],
            ['type' => 'weight', 'value' => 80, 'measuredAt' => '2026-12-30T10:00:00Z'],
            ['type' => 'weight', 'value' => 80, 'measuredAt' => 'yesterday-ish', 'externalId' => 'w2'],
            ['type' => 'weight', 'value' => 80, 'measuredAt' => '2026-12-30T10:00:00Z', 'externalId' => 'w3'],
        ]]);

        self::assertSame(1, $result['created']);
        self::assertSame([0, 1, 2], array_column($result['errors'], 'index'));
    }

    public function testRejectedItemIsNeverPersisted(): void
    {
        $result = $this->service([])->sync(['metrics' => [
            ['type' => 'weight', 'value' => 80, 'measuredAt' => '2026-12-30T10:00:00', 'externalId' => 'no-offset'],
            ['type' => 'steps', 'value' => 10, 'measuredAt' => '2026-12-30T10:00:00Z', 'endAt' => '2026-12-30T09:00:00Z', 'externalId' => 'backwards'],
            ['type' => ['weight'], 'value' => 80, 'measuredAt' => '2026-12-30T10:00:00Z', 'externalId' => ['a']],
        ]]);

        self::assertSame(0, $result['created']);
        self::assertCount(3, $result['errors']);
        self::assertSame([], $this->persisted);
    }

    public function testRejectedRepetitionKeepsTheFirstReading(): void
    {
        $this->service([])->sync(['metrics' => [
            ['type' => 'weight', 'value' => 80, 'measuredAt' => '2026-12-30T10:00:00Z', 'externalId' => 'w1'],
            ['type' => 'weight', 'value' => 95, 'measuredAt' => 'broken', 'externalId' => 'w1'],
        ]]);

        self::assertCount(1, $this->persisted);
        self::assertSame(80.0, $this->persisted[0]->getValue());
    }

    public function testInstantIsStoredInUtcWhateverTheUserTimezone(): void
    {
        $this->service([])->sync(['metrics' => [
            ['type' => 'weight', 'value' => 80, 'measuredAt' => '2026-12-30T23:30:00-05:00', 'externalId' => 'w1'],
        ]]);

        $stored = $this->persisted[0]->getMeasuredAt();
        self::assertSame('UTC', $stored->getTimezone()->getName());
        self::assertSame(strtotime('2026-12-31T04:30:00Z'), $stored->getTimestamp());
    }

    public function testStepsPerHourKeepTheirInterval(): void
    {
        $result = $this->service([])->sync(['metrics' => [
            ['type' => 'steps', 'value' => 320, 'measuredAt' => '2026-12-30T08:00:00-03:00', 'endAt' => '2026-12-30T09:00:00-03:00', 'externalId' => 'ble:020000000001:steps:2026123008'],
            ['type' => 'steps', 'value' => 510, 'measuredAt' => '2026-12-30T09:00:00-03:00', 'endAt' => '2026-12-30T10:00:00-03:00', 'externalId' => 'ble:020000000001:steps:2026123009'],
        ]]);

        self::assertSame([2, []], [$result['created'], $result['errors']]);
        self::assertSame(['count', '2026-12-30 12:00'], [$this->persisted[0]->getUnit(), $this->persisted[0]->getEndAt()->format('Y-m-d H:i')]);
    }

    public function testRejectsBatchAboveLimit(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->service([])->sync(['metrics' => array_fill(0, HealthSyncService::MAX_ITEMS + 1, [])]);
    }

    public function testRejectsNonListMetrics(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->service([])->sync(['metrics' => ['a' => []]]);
    }

    private function service(array $existing, ?HealthDevice $device = null): HealthSyncService
    {
        $manager = $this->createStub(EntityManagerInterface::class);
        $manager->method('persist')->willReturnCallback(function (object $entity): void {
            $this->persisted[] = $entity;
        });

        $repository = $this->createStub(HealthMetricRepository::class);
        $repository->method('findByExternalIds')->willReturn($existing);

        $devices = $this->createStub(HealthDeviceUpsertService::class);
        $devices->method('upsert')->willReturn($device ?? new HealthDevice());

        $currentPeople = $this->createStub(HealthCurrentPeople::class);
        $currentPeople->method('get')->willReturn($this->people);

        return new HealthSyncService($manager, $repository, $devices, $currentPeople);
    }
}
