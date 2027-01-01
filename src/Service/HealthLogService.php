<?php

namespace ControleOnline\Service;

/**
 * Health log of the authenticated person: what happened each day and the plans that were in force. It registers
 * only; nothing is calculated, suggested or reminded from medication and protocols.
 */
class HealthLogService
{
    public const MAX_ENTRIES = 200;
    public const MAX_PLANS = 20;
    public const MAX_PER_PAGE = 500;

    public function __construct(
        private readonly HealthLogStore $store,
        private readonly HealthCurrentPeople $currentPeople,
    ) {
    }

    public function list(mixed $from, mixed $to, mixed $page, mixed $perPage): array
    {
        $page = self::positive($page, 'page', 1, 100000);
        $perPage = self::positive($perPage, 'itemsPerPage', 100, self::MAX_PER_PAGE);
        $found = $this->store->entries(
            $this->currentPeople->get(),
            HealthLogInput::date($from, 'from'),
            HealthLogInput::date($to, 'to'),
            $perPage,
            ($page - 1) * $perPage
        );

        return ['total' => $found['total'], 'page' => $page, 'entries' => array_map(self::entryView(...), $found['rows'])];
    }

    public function read(int $id): ?array
    {
        $entry = $this->store->entry($this->currentPeople->get(), $id);

        return $entry === null ? null : self::entryView($entry);
    }

    public function save(array $request): array
    {
        $people = $this->currentPeople->get();
        $timezone = HealthClock::timezone($request['timezone'] ?? null);

        return $this->batch(
            $request,
            'entries',
            self::MAX_ENTRIES,
            static fn (mixed $item): array => HealthLogInput::entry($item, $timezone),
            fn (?int $id, array $entry): int => $this->store->saveEntry($people, $id, $entry, $timezone)
        );
    }

    public function plans(mixed $type, mixed $date): array
    {
        if ($type !== null && !in_array($type, HealthLogInput::PLANS, true)) {
            throw new \InvalidArgumentException('type must be one of: ' . implode(', ', HealthLogInput::PLANS));
        }

        return ['plans' => array_map(static fn (array $plan): array => [
            'id' => $plan['id'],
            'externalId' => $plan['payload']['externalId'] ?? null,
            'importId' => $plan['payload']['importId'] ?? null,
            'type' => $plan['type'],
            'name' => $plan['payload']['name'] ?? null,
            'validFrom' => $plan['validFrom'],
            'validTo' => $plan['validTo'],
            'items' => $plan['payload']['items'] ?? [],
        ], $this->store->plans($this->currentPeople->get(), $type, HealthLogInput::date($date, 'date')))];
    }

    public function savePlans(array $request): array
    {
        $people = $this->currentPeople->get();

        return $this->batch($request, 'plans', self::MAX_PLANS, HealthLogInput::plan(...), fn (?int $id, array $plan): int => $this->store->savePlan($people, $id, $plan));
    }

    public function delete(int $id, bool $plan): bool
    {
        $people = $this->currentPeople->get();

        return $this->store->exclusively($people, fn (): bool => $this->store->delete($people, [$id], $plan)['rows'] > 0);
    }

    public function imports(): array
    {
        $people = $this->currentPeople->get();
        $imports = [];
        foreach (['entries' => false, 'plans' => true] as $count => $plans) {
            foreach ($this->store->known($people, $plans) as $row) {
                $id = $row['payload']['importId'] ?? null;
                if ($id !== null) {
                    $imports[$id] ??= ['importId' => (string) $id, 'createdAt' => $row['payload']['importedAt'] ?? null, 'entries' => 0, 'plans' => 0];
                    ++$imports[$id][$count];
                }
            }
        }
        usort($imports, static fn (array $a, array $b): int => $b['createdAt'] <=> $a['createdAt']);

        return ['imports' => $imports];
    }

    /**
     * @return array{entries: int, plans: int, measures: int}|null null when there is no such import
     */
    public function undoImport(string $importId): ?array
    {
        $people = $this->currentPeople->get();

        return $this->store->exclusively($people, function () use ($people, $importId): ?array {
            $ids = fn (bool $plans): array => array_values(array_map(
                static fn (array $row): int => $row['id'],
                array_filter($this->store->known($people, $plans), static fn (array $row): bool => ($row['payload']['importId'] ?? null) === $importId)
            ));
            $entries = $this->store->delete($people, $ids(false), false);
            $plans = $this->store->delete($people, $ids(true), true);

            return $entries['rows'] + $plans['rows'] === 0
                ? null
                : ['entries' => $entries['rows'], 'plans' => $plans['rows'], 'measures' => $entries['measures']];
        });
    }

    /**
     * Creates or replaces by externalId. An import never touches what it did not create or what the person edited
     * afterwards, so undoing it leaves everything else as it was.
     */
    private function batch(array $request, string $field, int $max, callable $validate, callable $save): array
    {
        $items = $request[$field] ?? null;
        if (!is_array($items) || !array_is_list($items) || $items === [] || count($items) > $max) {
            throw new \InvalidArgumentException(sprintf('%s must be a list of 1 to %d items', $field, $max));
        }
        $importId = isset($request['importId']) ? HealthLogInput::id($request['importId'], 'importId') : null;
        $people = $this->currentPeople->get();

        return $this->store->exclusively($people, function () use ($items, $importId, $people, $field, $validate, $save): array {
            $known = $this->store->known($people, $field === 'plans');
            $now = HealthClock::toStorage(new \DateTimeImmutable())->format(\DateTimeInterface::ATOM);
            $result = ['created' => 0, 'updated' => 0, 'existing' => 0, 'errors' => [], 'items' => []];
            foreach ($items as $index => $item) {
                try {
                    $data = $validate($item);
                } catch (\InvalidArgumentException $exception) {
                    $result['errors'][] = ['index' => $index, 'error' => $exception->getMessage()];
                    continue;
                }

                $current = $known[$data['externalId']] ?? null;
                $before = $current['payload'] ?? [];
                if ($current !== null && $importId !== null && (($before['importId'] ?? null) !== $importId || isset($before['editedAt']))) {
                    $status = 'existing';
                    $id = $current['id'];
                } else {
                    $status = $current === null ? 'created' : 'updated';
                    $data['payload'] += [
                        'externalId' => $data['externalId'],
                        'importId' => $current === null ? $importId : $before['importId'] ?? null,
                        'importedAt' => $current === null ? ($importId === null ? null : $now) : $before['importedAt'] ?? null,
                        'editedAt' => $current !== null && $importId === null ? $now : null,
                    ];
                    $id = $save($current['id'] ?? null, $data);
                    $known[$data['externalId']] = ['id' => $id, 'payload' => $data['payload']];
                }
                ++$result[$status];
                $result['items'][] = ['index' => $index, 'id' => $id, 'status' => $status];
            }

            return $result;
        });
    }

    private static function entryView(array $entry): array
    {
        $payload = $entry['payload'];
        $measures = $entry['measures'];
        $glucose = $measures['blood_glucose']['value'] ?? $payload['glucose'] ?? null;
        unset($measures['blood_glucose']);
        $view = [
            'id' => $entry['id'],
            'externalId' => $payload['externalId'] ?? null,
            'importId' => $payload['importId'] ?? null,
            'date' => $entry['date'],
            'time' => $payload['time'] ?? null,
            'measures' => $measures === [] ? new \stdClass() : $measures,
            'glucose' => $glucose,
        ];
        foreach (HealthLogInput::TEXTS as $field) {
            $view[$field] = $payload[$field] ?? null;
        }

        return $view;
    }

    private static function positive(mixed $value, string $field, int $default, int $max): int
    {
        if ($value === null || $value === '') {
            return $default;
        }
        $number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => $max]]);
        if ($number === false) {
            throw new \InvalidArgumentException(sprintf('%s must be from 1 to %d', $field, $max));
        }

        return $number;
    }
}
