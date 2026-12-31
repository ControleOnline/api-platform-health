<?php

namespace ControleOnline\Tests\Service;

use ControleOnline\Service\HealthMetricCatalog;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class HealthMetricCatalogTest extends TestCase
{
    public function testUnitIsDecidedByType(): void
    {
        self::assertSame('kg', HealthMetricCatalog::unitFor('weight'));
        self::assertSame('percent', HealthMetricCatalog::unitFor('body_fat'));
        self::assertSame('count', HealthMetricCatalog::unitFor('steps'));
    }

    public function testTypeIsNormalized(): void
    {
        self::assertSame('body_fat', HealthMetricCatalog::normalizeType('  Body_Fat '));
    }

    public function testUnknownTypeIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        HealthMetricCatalog::normalizeType('mood');
    }

    public function testNumericStringIsAccepted(): void
    {
        self::assertSame(82.4, HealthMetricCatalog::normalizeValue('weight', '82.4'));
    }

    #[DataProvider('invalidValues')]
    public function testInvalidValuesAreRejected(string $type, mixed $value): void
    {
        $this->expectException(\InvalidArgumentException::class);
        HealthMetricCatalog::normalizeValue($type, $value);
    }

    public static function invalidValues(): iterable
    {
        yield 'negative' => ['weight', -1];
        yield 'above max' => ['body_fat', 101];
        yield 'not numeric' => ['weight', 'heavy'];
        yield 'null' => ['steps', null];
        yield 'infinite' => ['steps', INF];
    }
}
