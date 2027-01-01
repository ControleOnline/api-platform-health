<?php

namespace ControleOnline\Service;

use ControleOnline\Repository\HealthMetricRepository;

/**
 * Totals per day of the cumulative metrics of the authenticated person, with the rules of HealthTotals.
 */
class HealthDailyTotalsService
{
    public const TYPES = ['steps', 'distance', 'active_calories', 'total_calories', 'sleep_duration'];
    public const MAX_DAYS = 31;

    public function __construct(
        private readonly HealthMetricRepository $metrics,
        private readonly HealthCurrentPeople $currentPeople,
    ) {
    }

    public function totals(mixed $type, mixed $from, mixed $to, \DateTimeZone $timezone): array
    {
        $people = $this->currentPeople->get();
        if (!in_array($type, self::TYPES, true)) {
            throw new \InvalidArgumentException('type must be one of: ' . implode(', ', self::TYPES));
        }
        $first = self::day($from, 'from', $timezone);
        $last = self::day($to, 'to', $timezone);
        if ($last < $first) {
            throw new \InvalidArgumentException('to must not be before from');
        }
        if ($last > $first->modify(sprintf('+%d days', self::MAX_DAYS - 1))) {
            throw new \InvalidArgumentException(sprintf('The period must have at most %d days', self::MAX_DAYS));
        }

        $days = [];
        for ($day = $first; $day <= $last; $day = $day->modify('+1 day')) {
            // One day at a time: a watch may record thousands of intervals.
            $metrics = $this->metrics->startedBetween($people, [$type], ...HealthTotals::window($type, $day));
            $best = HealthTotals::best($metrics);
            $days[] = ['date' => $day->format('Y-m-d'), 'value' => $best === null ? null : round($best['value'], 1)];
            $this->metrics->release($metrics);
        }

        return ['type' => $type, 'unit' => HealthMetricCatalog::unitFor($type), 'timezone' => $timezone->getName(), 'days' => $days];
    }

    private static function day(mixed $value, string $field, \DateTimeZone $timezone): \DateTimeImmutable
    {
        $day = is_string($value) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $value, $timezone) : false;
        if ($day === false || $day->format('Y-m-d') !== $value) {
            throw new \InvalidArgumentException(sprintf('%s must be a date, like 2026-12-31', $field));
        }

        return $day;
    }
}
