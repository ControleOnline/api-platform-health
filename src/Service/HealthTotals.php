<?php

namespace ControleOnline\Service;

use ControleOnline\Entity\HealthMetric;

/**
 * Totals of cumulative metrics (steps, calories, distance, sleep) without double counting:
 *  1. inside one device, an interval overlapping a longer one is ignored (a daily total
 *     already contains its hourly parts); the remaining intervals are added;
 *  2. between devices nothing is added: phone and watch count the same walk, so the
 *     device with the highest total wins.
 */
final class HealthTotals
{
    /**
     * @param iterable<HealthMetric> $metrics of a single type
     * @return array{value: float, start: \DateTimeImmutable, end: \DateTimeImmutable}|null
     */
    public static function best(iterable $metrics): ?array
    {
        $byDevice = [];
        foreach ($metrics as $metric) {
            $byDevice[$metric->getHealthDevice() ? 'd' . spl_object_id($metric->getHealthDevice()) : $metric->getSource()][] = $metric;
        }

        $best = null;
        foreach ($byDevice as $items) {
            $total = self::deviceTotal($items);
            if ($best === null || $total['value'] > $best['value']) {
                $best = $total;
            }
        }

        return $best;
    }

    /**
     * A day of the person, local time. A night belongs to the day it ends: it starts from 18:00 of the day before on.
     *
     * @return array{\DateTimeImmutable, \DateTimeImmutable} [from, to)
     */
    public static function window(string $type, \DateTimeImmutable $day): array
    {
        return $type === 'sleep_duration'
            ? [$day->modify('-1 day')->setTime(18, 0), $day->setTime(18, 0)]
            : [$day, $day->modify('+1 day')];
    }

    private static function deviceTotal(array $metrics): array
    {
        $spans = array_map(static fn (HealthMetric $metric): array => [
            'value' => $metric->getValue(),
            'start' => $metric->getMeasuredAt(),
            'end' => $metric->getEndAt() ?? $metric->getMeasuredAt(),
        ], $metrics);
        usort($spans, static fn (array $a, array $b): int => self::seconds($b) <=> self::seconds($a) ?: $b['value'] <=> $a['value']);

        $kept = [];
        foreach ($spans as $span) {
            foreach ($kept as $other) {
                if (self::overlaps($span, $other)) {
                    continue 2;
                }
            }
            $kept[] = $span;
        }

        return [
            'value' => array_sum(array_column($kept, 'value')),
            'start' => min(array_column($kept, 'start')),
            'end' => max(array_column($kept, 'end')),
        ];
    }

    private static function overlaps(array $a, array $b): bool
    {
        return $a['start'] == $b['start'] || ($a['start'] < $b['end'] && $b['start'] < $a['end']);
    }

    private static function seconds(array $span): int
    {
        return $span['end']->getTimestamp() - $span['start']->getTimestamp();
    }
}
