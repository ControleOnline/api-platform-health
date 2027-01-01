<?php

namespace ControleOnline\Service;

use ControleOnline\Entity\People;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

/**
 * Health log and plans of a person, in people_schedule (contexts health_*, company_id = the person), and the
 * measures of each entry, in health_metric. The only place that reads or writes them.
 *
 * Plain SQL on purpose: these rows are hidden from the ORM (PrivateHealthScheduleFilter) and, without entity
 * events, never reach the audit log. Every query is limited to the given person.
 */
class HealthLogStore
{
    private const LOG = 'health_log';
    private const PLAN = 'health_plan_';
    // Links a measure to its entry: health_metric.external_id.
    private const MEASURE = 'log:';

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @return array{total: int, rows: list<array<string, mixed>>} newest first
     */
    public function entries(People $people, ?string $from, ?string $to, int $limit, int $offset): array
    {
        $where = 'people_id = :people AND context = :context';
        $parameters = ['people' => $people->getId(), 'context' => self::LOG];
        if ($from !== null) {
            $where .= ' AND starts_at >= :from';
            $parameters['from'] = $from . ' 00:00:00';
        }
        if ($to !== null) {
            $where .= ' AND starts_at <= :to';
            $parameters['to'] = $to . ' 23:59:59';
        }

        return [
            'total' => (int) $this->connection->fetchOne("SELECT COUNT(*) FROM people_schedule WHERE {$where}", $parameters),
            'rows' => $this->withMeasures($people, $this->connection->fetchAllAssociative(
                "SELECT id, starts_at, payload FROM people_schedule WHERE {$where} ORDER BY starts_at DESC, id DESC LIMIT {$limit} OFFSET {$offset}",
                $parameters
            )),
        ];
    }

    public function entry(People $people, int $id): ?array
    {
        return $this->withMeasures($people, $this->connection->fetchAllAssociative(
            'SELECT id, starts_at, payload FROM people_schedule WHERE id = ? AND people_id = ? AND context = ?',
            [$id, $people->getId(), self::LOG]
        ))[0] ?? null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function plans(People $people, ?string $type, ?string $date): array
    {
        $where = 'people_id = :people AND context IN (:contexts)';
        $parameters = ['people' => $people->getId(), 'contexts' => array_map(static fn (string $name): string => self::PLAN . $name, $type === null ? HealthLogInput::PLANS : [$type])];
        if ($date !== null) {
            $where .= ' AND (starts_at IS NULL OR starts_at <= :date) AND (ends_at IS NULL OR ends_at >= :date)';
            $parameters['date'] = $date . ' 00:00:00';
        }

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'type' => substr($row['context'], strlen(self::PLAN)),
            'validFrom' => $row['starts_at'] === null ? null : substr($row['starts_at'], 0, 10),
            'validTo' => $row['ends_at'] === null ? null : substr($row['ends_at'], 0, 10),
            'payload' => self::decode($row['payload']),
        ], $this->connection->fetchAllAssociative(
            "SELECT id, context, starts_at, ends_at, payload FROM people_schedule WHERE {$where} ORDER BY starts_at DESC, id DESC",
            $parameters,
            ['contexts' => ArrayParameterType::STRING]
        ));
    }

    /**
     * Runs alone for the person, so that two identical requests at the same time do not create the same entry twice.
     */
    public function exclusively(People $people, callable $action): mixed
    {
        $lock = 'health_log_' . md5($this->connection->fetchOne('SELECT DATABASE()') . ':' . $people->getId());
        if ((int) $this->connection->fetchOne('SELECT GET_LOCK(?, 20)', [$lock]) !== 1) {
            throw new \RuntimeException('The health log of the person is busy');
        }
        try {
            return $this->connection->transactional($action);
        } finally {
            $this->connection->fetchOne('SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }

    /**
     * @return array<string, array{id: int, payload: array<string, mixed>}> entries or plans by externalId
     */
    public function known(People $people, bool $plans): array
    {
        $known = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT id, payload FROM people_schedule WHERE people_id = ? AND context IN (?)',
            [$people->getId(), $this->contexts($plans)],
            [ParameterType::INTEGER, ArrayParameterType::STRING]
        ) as $row) {
            $payload = self::decode($row['payload']);
            $known[(string) ($payload['externalId'] ?? '')] = ['id' => (int) $row['id'], 'payload' => $payload];
        }

        return $known;
    }

    /**
     * @param array{date: string, time: ?string, measures: array<string, float>, payload: array<string, mixed>} $entry
     */
    public function saveEntry(People $people, ?int $id, array $entry, \DateTimeZone $timezone): int
    {
        $start = $entry['date'] . ' ' . ($entry['time'] ?? '00:00') . ':00';
        $id = $this->save($people, $id, self::LOG, 'appointment', $start, null, $entry['payload'] + ['time' => $entry['time']]);

        $externalId = self::MEASURE . $id;
        $this->connection->executeStatement('DELETE FROM health_metric WHERE people_id = ? AND external_id = ?', [$people->getId(), $externalId]);
        $measuredAt = HealthClock::toStorage(self::instant($entry['date'], $entry['time'], $timezone))->format('Y-m-d H:i:s');
        $now = HealthClock::toStorage(new \DateTimeImmutable())->format('Y-m-d H:i:s');
        foreach ($entry['measures'] as $type => $value) {
            $this->connection->insert('health_metric', [
                'people_id' => $people->getId(),
                'type' => $type,
                'value' => $value,
                'unit' => HealthMetricCatalog::unitFor($type),
                'measured_at' => $measuredAt,
                'source' => 'manual',
                'external_id' => $externalId,
                'creation_date' => $now,
            ]);
        }

        return $id;
    }

    /**
     * @param array{type: string, validFrom: ?string, validTo: ?string, payload: array<string, mixed>} $plan
     */
    public function savePlan(People $people, ?int $id, array $plan): int
    {
        $midnight = static fn (?string $date): ?string => $date === null ? null : $date . ' 00:00:00';

        return $this->save($people, $id, self::PLAN . $plan['type'], 'recurring', $midnight($plan['validFrom']), $midnight($plan['validTo']), $plan['payload']);
    }

    /**
     * @param list<int> $ids
     * @return array{rows: int, measures: int}
     */
    public function delete(People $people, array $ids, bool $plans): array
    {
        $deleted = ['rows' => 0, 'measures' => 0];
        foreach ($ids as $id) {
            $rows = (int) $this->connection->executeStatement(
                'DELETE FROM people_schedule WHERE id = ? AND people_id = ? AND context IN (?)',
                [$id, $people->getId(), $this->contexts($plans)],
                [ParameterType::INTEGER, ParameterType::INTEGER, ArrayParameterType::STRING]
            );
            $deleted['rows'] += $rows;
            if ($rows > 0 && !$plans) {
                $deleted['measures'] += (int) $this->connection->executeStatement(
                    'DELETE FROM health_metric WHERE people_id = ? AND external_id = ?',
                    [$people->getId(), self::MEASURE . $id]
                );
            }
        }

        return $deleted;
    }

    private function save(People $people, ?int $id, string $context, string $mode, ?string $start, ?string $end, array $payload): int
    {
        $row = [
            'context' => $context,
            'mode' => $mode,
            'starts_at' => $start,
            'ends_at' => $end,
            'payload' => json_encode(array_filter($payload, static fn (mixed $value): bool => $value !== null), JSON_THROW_ON_ERROR),
        ];
        if ($id !== null) {
            $this->connection->update('people_schedule', $row, ['id' => $id, 'people_id' => $people->getId()]);

            return $id;
        }
        // The owner is also the "company", which the table requires: no company has anything to do with this row.
        $this->connection->insert('people_schedule', $row + ['people_id' => $people->getId(), 'company_id' => $people->getId()]);

        return (int) $this->connection->lastInsertId();
    }

    private function withMeasures(People $people, array $rows): array
    {
        if ($rows === []) {
            return [];
        }
        $measures = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT external_id, type, value, unit FROM health_metric WHERE people_id = ? AND external_id IN (?) ORDER BY id',
            [$people->getId(), array_map(static fn (array $row): string => self::MEASURE . $row['id'], $rows)],
            [ParameterType::INTEGER, ArrayParameterType::STRING]
        ) as $measure) {
            $measures[$measure['external_id']][$measure['type']] = ['value' => (float) $measure['value'], 'unit' => $measure['unit']];
        }

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'date' => substr($row['starts_at'], 0, 10),
            'measures' => $measures[self::MEASURE . $row['id']] ?? [],
            'payload' => self::decode($row['payload']),
        ], $rows);
    }

    /**
     * Without a time, noon: far enough from midnight to stay on the same day in any screen.
     */
    private static function instant(string $date, ?string $time, \DateTimeZone $timezone): \DateTimeImmutable
    {
        $instant = new \DateTimeImmutable($date . ' ' . ($time ?? '12:00'), $timezone);

        return $time === null && $instant > new \DateTimeImmutable() ? $instant->setTime(0, 0) : $instant;
    }

    private function contexts(bool $plans): array
    {
        return $plans ? array_map(static fn (string $type): string => self::PLAN . $type, HealthLogInput::PLANS) : [self::LOG];
    }

    private static function decode(?string $payload): array
    {
        return json_decode((string) $payload, true) ?: [];
    }
}
