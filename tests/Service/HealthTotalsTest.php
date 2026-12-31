<?php

namespace ControleOnline\Tests\Service;

use ControleOnline\Entity\HealthDevice;
use ControleOnline\Entity\HealthMetric;
use ControleOnline\Service\HealthTotals;
use PHPUnit\Framework\TestCase;

class HealthTotalsTest extends TestCase
{
    public function testNoDataIsNull(): void
    {
        self::assertNull(HealthTotals::best([]));
    }

    public function testDevicesAreNeverAdded(): void
    {
        $phone = new HealthDevice();
        $watch = new HealthDevice();

        self::assertSame(6000.0, HealthTotals::best([
            $this->steps(5000, '00:00', '23:00', $phone),
            $this->steps(6000, '00:00', '23:00', $watch),
        ])['value']);
    }

    public function testDailyTotalIgnoresItsOwnParts(): void
    {
        $watch = new HealthDevice();

        self::assertSame(5000.0, HealthTotals::best([
            $this->steps(300, '08:00', '09:00', $watch),
            $this->steps(5000, '00:00', '23:00', $watch),
            $this->steps(200, '10:00', null, $watch),
        ])['value']);
    }

    public function testSeparateIntervalsOfOneDeviceAreAdded(): void
    {
        $watch = new HealthDevice();
        $best = HealthTotals::best([
            $this->steps(300, '08:00', '09:00', $watch),
            $this->steps(200, '09:00', '10:00', $watch),
        ]);

        self::assertSame(500.0, $best['value']);
        self::assertSame('08:00', $best['start']->format('H:i'));
        self::assertSame('10:00', $best['end']->format('H:i'));
    }

    private function steps(float $value, string $start, ?string $end, HealthDevice $device): HealthMetric
    {
        return (new HealthMetric())->setType('steps')->setValue($value)->setHealthDevice($device)
            ->setMeasuredAt(new \DateTimeImmutable('2026-12-30 ' . $start . ' UTC'))
            ->setEndAt($end === null ? null : new \DateTimeImmutable('2026-12-30 ' . $end . ' UTC'));
    }
}
