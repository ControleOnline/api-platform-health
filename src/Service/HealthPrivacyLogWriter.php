<?php

namespace ControleOnline\Service;

use ControleOnline\Entity\HealthDevice;
use ControleOnline\Entity\HealthDeviceReport;
use ControleOnline\Entity\HealthGoal;
use ControleOnline\Entity\HealthMetric;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;

/**
 * The platform audit log copies every entity's values and staff can read it through /logs.
 * Health data belongs only to its owner, so it never reaches that log.
 */
#[AsDecorator(SystemLogWriter::class)]
class HealthPrivacyLogWriter extends SystemLogWriter
{
    private const PRIVATE = [HealthDevice::class, HealthDeviceReport::class, HealthGoal::class, HealthMetric::class];

    public function write(
        string $type,
        string $action,
        ?string $class = null,
        ?int $row = null,
        array $payload = [],
        ?string $channel = null,
    ): bool {
        return !in_array($class, self::PRIVATE, true)
            && parent::write($type, $action, $class, $row, $payload, $channel);
    }

    public function writeMany(array $records): int
    {
        return parent::writeMany(array_values(array_filter(
            $records,
            static fn (array $record): bool => !in_array($record['class'] ?? null, self::PRIVATE, true)
        )));
    }
}
