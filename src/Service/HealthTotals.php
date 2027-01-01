<?php

namespace ControleOnline\Service;

use ControleOnline\Entity\HealthMetric;

/**
 * Totals of cumulative metrics (steps, calories, distance, sleep) without double counting:
 *  1. inside one device, an interval overlapping a longer one is ignored (a daily total
 *     already contains its hourly parts); the remaining intervals are added;
 *  2. devices that send short intervals complete each other: at the same time the highest
 *     value wins, different times are added;
 *  3. a device that sends the day as one total competes as a whole with that set, because
 *     there is no way to know which hours it already contains;
 *  4. sleep is never completed by another device: two watches saw the same night.
 */
final class HealthTotals
{
    /** From this length on, an interval is a total of the day so far and not a part of it. */
    private const DAY_TOTAL_SECONDS = 6 * 3600;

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

        $candidates = [];
        $hourly = [];
        foreach ($byDevice as $items) {
            $spans = self::deviceSpans($items);
            if ($items[0]->getType() !== 'sleep_duration' && max(array_map(self::seconds(...), $spans)) < self::DAY_TOTAL_SECONDS) {
                array_push($hourly, ...$spans);
            } else {
                $candidates[] = $spans;
            }
        }
        if ($hourly !== []) {
            $candidates[] = self::bestWithoutOverlap($hourly);
        }

        $best = null;
        foreach ($candidates as $spans) {
            $value = array_sum(array_column($spans, 'value'));
            if ($best === null || $value > $best['value']) {
                $best = ['value' => $value, 'start' => min(array_column($spans, 'start')), 'end' => max(array_column($spans, 'end'))];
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

    /**
     * Spans that do not overlap and add up to the most (weighted interval scheduling). Of intervals that cross
     * only in part one is left out entirely: a little may be missing, nothing is counted twice.
     *
     * @param non-empty-list<array{value: float, start: \DateTimeImmutable, end: \DateTimeImmutable}> $spans
     */
    private static function bestWithoutOverlap(array $spans): array
    {
        usort($spans, static fn (array $a, array $b): int => $a['end'] <=> $b['end'] ?: $a['start'] <=> $b['start']);

        $totals = [0.0]; // $totals[$n]: the most the first $n spans can give
        $compatible = [];
        foreach ($spans as $i => $span) {
            // In this order, the spans that may come before this one are always the first ones.
            [$low, $high] = [0, $i];
            while ($low < $high) {
                $middle = intdiv($low + $high, 2);
                $fits = $spans[$middle]['end'] <= $span['start'] && $spans[$middle]['start'] < $span['start'];
                [$low, $high] = $fits ? [$middle + 1, $high] : [$low, $middle];
            }
            $compatible[$i] = $low;
            $totals[$i + 1] = max($totals[$i], $totals[$low] + $span['value']);
        }

        $chosen = [];
        for ($n = count($spans); $n > 0;) {
            if ($totals[$n] > $totals[$n - 1]) {
                $chosen[] = $spans[$n - 1];
                $n = $compatible[$n - 1];
            } else {
                --$n;
            }
        }

        return $chosen ?: [$spans[0]];
    }

    private static function deviceSpans(array $metrics): array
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

        return $kept;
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
