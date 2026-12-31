<?php

namespace ControleOnline\Tests\Service;

use ControleOnline\Entity\HealthDevice;
use ControleOnline\Entity\HealthMetric;
use ControleOnline\Entity\People;
use ControleOnline\Repository\HealthDeviceRepository;
use ControleOnline\Repository\HealthMetricRepository;
use ControleOnline\Service\HealthCurrentPeople;
use ControleOnline\Service\HealthGoalService;
use ControleOnline\Service\HealthSummaryService;
use PHPUnit\Framework\TestCase;

class HealthSummaryServiceTest extends TestCase
{
    private const NO_GOALS = ['weight' => null, 'steps' => null, 'calories' => null];

    public function testWithoutDataEverythingIsNull(): void
    {
        $summary = $this->summary([]);

        self::assertSame('2026-12-30', $summary['date']);
        self::assertNull($summary['weight']);
        self::assertNull($summary['sleep']);
        self::assertNull($summary['restingHeartRate']);
        self::assertNull($summary['lastWatchSync']);
        self::assertNull($summary['lastScaleReading']);
        self::assertSame(['steps' => null, 'activeCalories' => null, 'totalCalories' => null, 'distance' => null], $summary['today']);
        self::assertSame([null], array_values(array_unique($summary['composition'], SORT_REGULAR)));
        self::assertSame(self::NO_GOALS, $summary['goals']);
    }

    public function testWeightComparesWithThePreviousWeighingNotItsCopy(): void
    {
        $scale = (new HealthDevice())->setKind('scale')->setProvider('ble')->setName('OKOK')
            ->setLastSyncAt(new \DateTimeImmutable('2026-12-30T10:00:05Z'));
        $summary = $this->summary([
            $this->metric('weight', 82.4, '2026-12-30T10:00:00Z', null, $scale),
            $this->metric('weight', 82.4, '2026-12-30T09:59:30Z'),
            $this->metric('weight', 83.1, '2026-12-28T10:00:00Z'),
        ], [$scale]);

        self::assertSame(82.4, $summary['weight']['value']);
        self::assertSame('2026-12-30T07:00:00-03:00', $summary['weight']['measuredAt']);
        self::assertSame('OKOK', $summary['weight']['device']['name']);
        self::assertSame(83.1, $summary['weight']['previous']['value']);
        self::assertSame(-0.7, $summary['weight']['change']);
        self::assertSame('2026-12-30T07:00:05-03:00', $summary['lastScaleReading']);
        self::assertNull($summary['lastWatchSync']);
    }

    public function testDayAndNightFollowThePersonTimezone(): void
    {
        $summary = $this->summary([
            $this->metric('steps', 900, '2026-12-30T02:00:00Z', '2026-12-30T02:30:00Z'), // 23h of the 29th in Sao Paulo
            $this->metric('steps', 4000, '2026-12-30T03:00:00Z', '2026-12-30T20:00:00Z'),
            $this->metric('sleep_duration', 400, '2026-12-30T02:30:00Z', '2026-12-30T09:10:00Z'),
        ]);

        self::assertSame(4000.0, $summary['today']['steps']);
        self::assertSame(400, $summary['sleep']['minutes']);
        self::assertSame('2026-12-29T23:30:00-03:00', $summary['sleep']['startedAt']);
    }

    private function metric(string $type, float $value, string $at, ?string $end = null, ?HealthDevice $device = null): HealthMetric
    {
        return (new HealthMetric())->setType($type)->setValue($value)->setHealthDevice($device)
            ->setMeasuredAt(new \DateTimeImmutable($at))->setEndAt($end === null ? null : new \DateTimeImmutable($end));
    }

    private function summary(array $metrics, array $devices = []): array
    {
        usort($metrics, static fn (HealthMetric $a, HealthMetric $b): int => $b->getMeasuredAt() <=> $a->getMeasuredAt());
        $repository = $this->createStub(HealthMetricRepository::class);
        $repository->method('latest')->willReturnCallback(
            static fn (People $p, string $type, ?\DateTimeImmutable $before = null): ?HealthMetric => array_values(array_filter(
                $metrics,
                static fn (HealthMetric $m): bool => $m->getType() === $type && ($before === null || $m->getMeasuredAt() < $before)
            ))[0] ?? null
        );
        $repository->method('startedBetween')->willReturnCallback(
            static fn (People $p, array $types, \DateTimeImmutable $from, \DateTimeImmutable $to): array => array_values(array_filter(
                $metrics,
                static fn (HealthMetric $m): bool => in_array($m->getType(), $types, true) && $m->getMeasuredAt() >= $from && $m->getMeasuredAt() < $to
            ))
        );
        $deviceRepository = $this->createStub(HealthDeviceRepository::class);
        $deviceRepository->method('findSynced')->willReturn($devices);
        $goals = $this->createStub(HealthGoalService::class);
        $goals->method('read')->willReturn(self::NO_GOALS);
        $current = $this->createStub(HealthCurrentPeople::class);
        $current->method('get')->willReturn(new People());

        return (new HealthSummaryService($repository, $deviceRepository, $goals, $current))
            ->summary(new \DateTimeZone('America/Sao_Paulo'), new \DateTimeImmutable('2026-12-30T21:00:00Z'));
    }
}
