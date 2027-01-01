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

    public function testDayTotalsOfTwoDevicesAreNeverAdded(): void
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

    public function testSameHourInTwoWatchesCountsTheHighest(): void
    {
        self::assertSame(500.0, $this->value([
            $this->steps(400, '08:00', '09:00', $a = new HealthDevice()),
            $this->steps(500, '08:00', '09:00', new HealthDevice()),
        ]));
        self::assertSame(700.0, $this->value([
            $this->steps(400, '08:00', '09:00', $a),
            $this->steps(200, '09:00', '10:00', $a),
            $this->steps(500, '08:00', '09:00', new HealthDevice()),
        ]));
    }

    public function testWatchesUsedAtDifferentTimesAreAdded(): void
    {
        $morning = new HealthDevice();
        $afternoon = new HealthDevice();
        $best = HealthTotals::best([
            $this->steps(1000, '08:00', '09:00', $morning),
            $this->steps(700, '14:00', '15:00', $afternoon),
            $this->steps(300, '10:00', '11:00', $morning),
            $this->steps(900, '15:00', '16:00', $afternoon),
        ]);

        self::assertSame(2900.0, $best['value']);
        self::assertSame(['08:00', '16:00'], [$best['start']->format('H:i'), $best['end']->format('H:i')]);
    }

    public function testDayTotalOfThePhoneCompetesWithTheWatchesAsAWhole(): void
    {
        $hours = [
            $this->steps(1000, '08:00', '09:00', new HealthDevice()),
            $this->steps(900, '20:00', '21:00', new HealthDevice()),
        ];

        self::assertSame(1900.0, $this->value([...$hours, $this->steps(1500, '00:00', '18:00', new HealthDevice())]));
        self::assertSame(2500.0, $this->value([...$hours, $this->steps(2500, '00:00', '18:00', new HealthDevice())]));
    }

    public function testIntervalsCrossingInPartAreNotCountedTwice(): void
    {
        $a = new HealthDevice();
        $b = new HealthDevice();

        self::assertSame(600.0, $this->value([$this->steps(600, '08:00', '09:00', $a), $this->steps(500, '08:30', '09:30', $b)]));
        // The one in the middle crosses both of its neighbours.
        self::assertSame(1100.0, $this->value([
            $this->steps(600, '08:00', '09:00', $a),
            $this->steps(700, '08:30', '09:30', $b),
            $this->steps(500, '09:00', '10:00', $a),
        ]));
        self::assertSame(1200.0, $this->value([
            $this->steps(600, '08:00', '09:00', $a),
            $this->steps(1200, '08:30', '09:30', $b),
            $this->steps(500, '09:00', '10:00', $a),
        ]));
    }

    public function testInstantInsideAnotherDevicesHourIsNotAdded(): void
    {
        self::assertSame(600.0, $this->value([
            $this->steps(600, '08:00', '09:00', new HealthDevice()),
            $this->steps(50, '08:00', null, new HealthDevice()),
        ]));
        self::assertSame(600.0, $this->value([
            $this->steps(600, '08:00', '09:00', new HealthDevice()),
            $this->steps(50, '08:20', null, new HealthDevice()),
        ]));
    }

    public function testNightOfTwoWatchesIsNeverAdded(): void
    {
        $a = new HealthDevice();
        $b = new HealthDevice();

        // Even when each watch saw a different part of the night.
        self::assertSame(240.0, $this->value([
            $this->steps(180, '00:00', '03:00', $a, 'sleep_duration'),
            $this->steps(240, '03:10', '07:10', $b, 'sleep_duration'),
        ]));
        self::assertSame(300.0, $this->value([
            $this->steps(180, '00:00', '03:00', $a, 'sleep_duration'),
            $this->steps(120, '03:30', '05:30', $a, 'sleep_duration'),
            $this->steps(240, '03:10', '07:10', $b, 'sleep_duration'),
        ]));
    }

    public function testNeverBeatsWhatNonOverlappingIntervalsAllow(): void
    {
        mt_srand(2492);
        for ($round = 0; $round < 200; ++$round) {
            $metrics = [];
            $raw = [];
            foreach ([new HealthDevice(), new HealthDevice(), new HealthDevice()] as $device) {
                for ($minute = mt_rand(0, 90); $minute < 400 && count($raw) < 10; $minute += mt_rand(60, 150)) {
                    $end = $minute + mt_rand(1, 59);
                    $raw[] = [$minute, $end, $value = mt_rand(0, 900)];
                    $metrics[] = $this->steps($value, sprintf('%02d:%02d', intdiv($minute, 60), $minute % 60), sprintf('%02d:%02d', intdiv($end, 60), $end % 60), $device);
                }
            }
            $expected = 0;
            for ($set = 0; $set < 1 << count($raw); ++$set) {
                $chosen = array_values(array_filter($raw, static fn (int $i): bool => (bool) ($set >> $i & 1), ARRAY_FILTER_USE_KEY));
                sort($chosen);
                for ($i = 1, $valid = true; $i < count($chosen); ++$i) {
                    $valid = $valid && $chosen[$i - 1][1] <= $chosen[$i][0];
                }
                $expected = $valid ? max($expected, array_sum(array_column($chosen, 2))) : $expected;
            }
            self::assertSame((float) $expected, $this->value($metrics));
        }
    }

    private function value(array $metrics): float
    {
        return HealthTotals::best($metrics)['value'];
    }

    private function steps(float $value, string $start, ?string $end, HealthDevice $device, string $type = 'steps'): HealthMetric
    {
        return (new HealthMetric())->setType($type)->setValue($value)->setHealthDevice($device)
            ->setMeasuredAt(new \DateTimeImmutable('2026-12-30 ' . $start . ' UTC'))
            ->setEndAt($end === null ? null : new \DateTimeImmutable('2026-12-30 ' . $end . ' UTC'));
    }
}
