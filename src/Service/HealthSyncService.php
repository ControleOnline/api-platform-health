<?php

namespace ControleOnline\Service;

use ControleOnline\Entity\HealthDevice;
use ControleOnline\Entity\HealthMetric;
use ControleOnline\Entity\People;
use ControleOnline\Repository\HealthMetricRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Batch upsert used by Health Connect sync, BLE readings and CSV import.
 * Every item needs an externalId so re-sending the same data never duplicates it.
 */
class HealthSyncService
{
    public const MAX_ITEMS = 500;

    public function __construct(
        private readonly EntityManagerInterface $manager,
        private readonly HealthMetricRepository $metrics,
        private readonly HealthDeviceUpsertService $devices,
        private readonly HealthCurrentPeople $currentPeople,
    ) {
    }

    public function sync(array $payload): array
    {
        $items = $payload['metrics'] ?? null;
        if (!is_array($items) || !array_is_list($items) || count($items) > self::MAX_ITEMS) {
            throw new \InvalidArgumentException(sprintf('"metrics" must be a list of at most %d items', self::MAX_ITEMS));
        }

        $people = $this->currentPeople->get();
        $device = isset($payload['device']) && is_array($payload['device'])
            ? $this->devices->upsert($people, $payload['device'])
            : null;
        $source = $device?->getProvider() ?? 'manual';

        $existing = $this->metrics->findByExternalIds($people, $this->externalIds($items));
        $result = ['created' => 0, 'updated' => 0, 'errors' => []];

        foreach ($items as $index => $item) {
            try {
                $key = $this->upsertItem($people, $device, $source, $item, $existing);
                $result[$key]++;
            } catch (\InvalidArgumentException $exception) {
                $result['errors'][] = ['index' => $index, 'error' => $exception->getMessage()];
            }
        }

        $this->manager->flush();
        $result['device'] = $device?->getId();

        return $result;
    }

    private function upsertItem(People $people, ?HealthDevice $device, string $source, mixed $item, array &$existing): string
    {
        if (!is_array($item)) {
            throw new \InvalidArgumentException('Each metric must be an object');
        }

        // Validate everything before touching the unit of work: a rejected item must leave no trace.
        $type = HealthMetricCatalog::normalizeType($item['type'] ?? '');
        $value = HealthMetricCatalog::normalizeValue($type, $item['value'] ?? null);
        $externalId = $this->externalId($item);
        if ($externalId === '' || mb_strlen($externalId) > 191) {
            throw new \InvalidArgumentException('externalId is required (max 191 chars)');
        }
        $measuredAt = HealthClock::parse($item['measuredAt'] ?? null, 'measuredAt');
        $endAt = isset($item['endAt']) ? HealthClock::parse($item['endAt'], 'endAt') : null;
        if ($endAt !== null && $endAt < $measuredAt) {
            throw new \InvalidArgumentException('endAt must not be before measuredAt');
        }

        $key = $type . '|' . $externalId;
        $metric = $existing[$key] ?? null;
        $status = $metric ? 'updated' : 'created';

        if (!$metric) {
            $metric = (new HealthMetric())->setPeople($people)->setType($type)->setExternalId($externalId);
            $this->manager->persist($metric);
            $existing[$key] = $metric;
        }

        $metric
            ->setValue($value)
            ->setUnit(HealthMetricCatalog::unitFor($type))
            ->setMeasuredAt($measuredAt)
            ->setEndAt($endAt)
            ->setSource($source)
            ->setHealthDevice($device);

        return $status;
    }

    private function externalIds(array $items): array
    {
        $ids = [];
        foreach ($items as $item) {
            if (is_array($item)) {
                $ids[] = $this->externalId($item);
            }
        }

        return array_values(array_filter($ids, static fn (string $id) => $id !== ''));
    }

    private function externalId(array $item): string
    {
        $id = $item['externalId'] ?? '';

        return is_scalar($id) ? trim((string) $id) : '';
    }
}
