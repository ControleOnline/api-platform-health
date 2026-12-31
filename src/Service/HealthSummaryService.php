<?php

namespace ControleOnline\Service;

use ControleOnline\Entity\HealthDevice;
use ControleOnline\Entity\HealthMetric;
use ControleOnline\Entity\People;
use ControleOnline\Repository\HealthDeviceRepository;
use ControleOnline\Repository\HealthMetricRepository;

/**
 * Everything the On Act home shows for the authenticated person. Missing data is null, never estimated.
 */
class HealthSummaryService
{
    private const COMPOSITION = [
        'bmi', 'body_fat', 'muscle_mass', 'lean_body_mass', 'body_water_mass',
        'bone_mass', 'visceral_fat', 'basal_metabolic_rate', 'height',
    ];
    private const TODAY = [
        'steps' => 'steps',
        'active_calories' => 'activeCalories',
        'total_calories' => 'totalCalories',
        'distance' => 'distance',
    ];
    // The same weigh-in may arrive twice (scale + Health Connect); it is not a previous one.
    private const SAME_WEIGHING = '-10 minutes';

    public function __construct(
        private readonly HealthMetricRepository $metrics,
        private readonly HealthDeviceRepository $devices,
        private readonly HealthGoalService $goals,
        private readonly HealthCurrentPeople $currentPeople,
    ) {
    }

    public function summary(\DateTimeZone $timezone, ?\DateTimeImmutable $now = null): array
    {
        $people = $this->currentPeople->get();
        $now = ($now ?? new \DateTimeImmutable())->setTimezone($timezone);
        $today = $now->setTime(0, 0);

        $composition = [];
        foreach (self::COMPOSITION as $type) {
            $composition[$type] = $this->reading($this->metrics->latest($people, $type), $timezone);
        }

        $devices = $this->devices->findSynced($people);

        return [
            'date' => $today->format('Y-m-d'),
            'timezone' => $timezone->getName(),
            'weight' => $this->weight($people, $timezone),
            'composition' => $composition,
            'today' => $this->today($people, $today),
            'sleep' => $this->sleep($people, $today),
            'restingHeartRate' => $this->reading($this->metrics->latest($people, 'resting_heart_rate'), $timezone),
            'heartRate' => $this->reading($this->metrics->latest($people, 'heart_rate'), $timezone),
            'lastWatchSync' => $this->lastSync($devices, $timezone, static fn (HealthDevice $d): bool => $d->getProvider() === 'health_connect' || in_array($d->getKind(), ['watch', 'band'], true)),
            'lastScaleReading' => $this->lastSync($devices, $timezone, static fn (HealthDevice $d): bool => $d->getKind() === 'scale'),
            'goals' => $this->goals->read(),
        ];
    }

    private function weight(People $people, \DateTimeZone $timezone): ?array
    {
        $latest = $this->metrics->latest($people, 'weight');
        if ($latest === null) {
            return null;
        }

        $previous = $this->metrics->latest($people, 'weight', $latest->getMeasuredAt()->modify(self::SAME_WEIGHING));

        return $this->reading($latest, $timezone) + [
            'previous' => $this->reading($previous, $timezone),
            'change' => $previous === null ? null : round($latest->getValue() - $previous->getValue(), 2),
        ];
    }

    private function today(People $people, \DateTimeImmutable $today): array
    {
        $byType = [];
        foreach ($this->metrics->startedBetween($people, array_keys(self::TODAY), $today, $today->modify('+1 day')) as $metric) {
            $byType[$metric->getType()][] = $metric;
        }

        $totals = [];
        foreach (self::TODAY as $type => $name) {
            $best = HealthTotals::best($byType[$type] ?? []);
            $totals[$name] = $best === null ? null : round($best['value'], 1);
        }

        return $totals;
    }

    /**
     * Last night: sleep that started from 18:00 yesterday on and before 18:00 today, local time.
     */
    private function sleep(People $people, \DateTimeImmutable $today): ?array
    {
        $best = HealthTotals::best($this->metrics->startedBetween(
            $people,
            ['sleep_duration'],
            $today->modify('-1 day')->setTime(18, 0),
            $today->setTime(18, 0)
        ));

        return $best === null ? null : [
            'minutes' => (int) round($best['value']),
            'startedAt' => $this->iso($best['start'], $today->getTimezone()),
            'endedAt' => $this->iso($best['end'], $today->getTimezone()),
        ];
    }

    private function reading(?HealthMetric $metric, \DateTimeZone $timezone): ?array
    {
        if ($metric === null) {
            return null;
        }

        $device = $metric->getHealthDevice();

        return [
            'value' => $metric->getValue(),
            'unit' => $metric->getUnit(),
            'measuredAt' => $this->iso($metric->getMeasuredAt(), $timezone),
            'device' => $device === null ? null : [
                'id' => $device->getId(),
                'name' => $device->getName() ?? $device->getModel() ?? $device->getBrand(),
                'kind' => $device->getKind(),
            ],
        ];
    }

    /**
     * @param list<HealthDevice> $devices newest sync first
     */
    private function lastSync(array $devices, \DateTimeZone $timezone, callable $matches): ?string
    {
        foreach ($devices as $device) {
            if ($matches($device)) {
                return $this->iso($device->getLastSyncAt(), $timezone);
            }
        }

        return null;
    }

    private function iso(\DateTimeImmutable $date, \DateTimeZone $timezone): string
    {
        return $date->setTimezone($timezone)->format(\DateTimeInterface::ATOM);
    }
}
