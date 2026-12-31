<?php

namespace ControleOnline\Tests\Service;

use ControleOnline\Service\HealthClock;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class HealthClockTest extends TestCase
{
    public function testStoredInstantSurvivesAnotherDefaultTimezone(): void
    {
        $instant = HealthClock::parse('2026-12-30T07:00:00-03:00', 'measuredAt');
        $hydrated = new \DateTimeImmutable($instant->format('Y-m-d H:i:s'), new \DateTimeZone('Asia/Tokyo'));

        self::assertSame($instant->getTimestamp(), HealthClock::fromStorage($hydrated)->getTimestamp());
    }

    #[DataProvider('invalidDates')]
    public function testInvalidDatesAreRejected(mixed $value): void
    {
        $this->expectException(\InvalidArgumentException::class);
        HealthClock::parse($value, 'measuredAt');
    }

    public static function invalidDates(): iterable
    {
        yield 'no offset' => ['2026-12-30T07:00:00'];
        yield 'relative' => ['yesterday'];
        yield 'epoch' => ['1970-01-01T00:00:00Z'];
        yield 'far future' => ['2999-01-01T00:00:00Z'];
        yield 'array' => [['2026-12-30T07:00:00Z']];
    }

    public function testUnknownTimezoneIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        HealthClock::timezone('Lua');
    }
}
