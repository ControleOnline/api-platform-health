<?php

namespace ControleOnline\Tests\Service;

use ControleOnline\Entity\HealthDevice;
use ControleOnline\Entity\HealthMetric;
use ControleOnline\Entity\People;
use ControleOnline\Repository\HealthMetricRepository;
use ControleOnline\Service\HealthCurrentPeople;
use ControleOnline\Service\HealthDailyTotalsService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class HealthDailyTotalsServiceTest extends TestCase
{
    public function testEachDayHasItsTotalWithoutAddingDevicesAndGapsAreNull(): void
    {
        $watch = (new HealthDevice())->setKind('watch');
        $phone = (new HealthDevice())->setKind('phone');
        $result = $this->totals('steps', '2026-12-28', '2026-12-30', [
            $this->metric('steps', 900, '2026-12-29T02:00:00Z', '2026-12-29T02:30:00Z', $watch), // 23h of the 28th in Sao Paulo
            $this->metric('steps', 4000, '2026-12-30T12:00:00Z', '2026-12-30T13:00:00Z', $watch),
            $this->metric('steps', 1000, '2026-12-30T14:00:00Z', '2026-12-30T15:00:00Z', $watch),
            $this->metric('steps', 4500, '2026-12-30T12:00:00Z', '2026-12-30T15:00:00Z', $phone),
        ]);

        self::assertSame('count', $result['unit']);
        self::assertSame([
            ['date' => '2026-12-28', 'value' => 900.0],
            ['date' => '2026-12-29', 'value' => null],
            ['date' => '2026-12-30', 'value' => 5000.0],
        ], $result['days']);
    }

    public function testANightBelongsToTheDayItEnds(): void
    {
        $result = $this->totals('sleep_duration', '2026-12-29', '2026-12-30', [
            $this->metric('sleep_duration', 400, '2026-12-30T02:30:00Z', '2026-12-30T09:10:00Z'),
        ]);

        self::assertSame([null, 400.0], array_column($result['days'], 'value'));
    }

    #[DataProvider('invalid')]
    public function testRefusesInvalidRequests(mixed $type, mixed $from, mixed $to): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->totals($type, $from, $to, []);
    }

    public static function invalid(): iterable
    {
        yield 'not cumulative' => ['weight', '2026-12-01', '2026-12-02'];
        yield 'list as type' => [['steps'], '2026-12-01', '2026-12-02'];
        yield 'missing date' => ['steps', null, '2026-12-02'];
        yield 'impossible date' => ['steps', '2026-02-30', '2026-03-01'];
        yield 'inverted' => ['steps', '2026-12-02', '2026-12-01'];
        yield 'too long' => ['steps', '2026-11-01', '2026-12-02'];
    }

    public function testAcceptsTheLongestPeriod(): void
    {
        self::assertCount(31, $this->totals('steps', '2026-12-01', '2026-12-31', [])['days']);
    }

    private function metric(string $type, float $value, string $at, string $end, ?HealthDevice $device = null): HealthMetric
    {
        return (new HealthMetric())->setType($type)->setValue($value)->setHealthDevice($device)
            ->setMeasuredAt(new \DateTimeImmutable($at))->setEndAt(new \DateTimeImmutable($end));
    }

    private function totals(mixed $type, mixed $from, mixed $to, array $metrics): array
    {
        $owner = new People();
        $repository = $this->createStub(HealthMetricRepository::class);
        $repository->method('startedBetween')->willReturnCallback(
            static fn (People $people, array $types, \DateTimeImmutable $start, \DateTimeImmutable $end): array => $people !== $owner ? [] : array_values(array_filter(
                $metrics,
                static fn (HealthMetric $m): bool => in_array($m->getType(), $types, true) && $m->getMeasuredAt() >= $start && $m->getMeasuredAt() < $end
            ))
        );
        $current = $this->createStub(HealthCurrentPeople::class);
        $current->method('get')->willReturn($owner);

        return (new HealthDailyTotalsService($repository, $current))->totals($type, $from, $to, new \DateTimeZone('America/Sao_Paulo'));
    }
}
