<?php

namespace ControleOnline\Service;

/**
 * Validates what the person registers. Messages name the field and never repeat its content.
 */
final class HealthLogInput
{
    public const TEXTS = ['medication', 'food', 'training', 'symptoms', 'notes', 'sources'];
    public const PLANS = ['meal_plan', 'foods', 'training', 'protocol'];
    public const MAX_PLAN_ITEMS = 500;
    private const MAX_TEXT = 10000;

    private const NUTRITION = ['kcal' => 'number', 'protein' => 'number', 'carbs' => 'number', 'fat' => 'number', 'note' => 'text'];
    private const ITEMS = [
        'meal_plan' => ['product' => 'text!', 'meal' => 'text', 'quantity' => 'number', 'unit' => 'text'] + self::NUTRITION,
        'foods' => ['product' => 'text!', 'base' => 'base'] + self::NUTRITION,
        'training' => ['weekday' => 'weekday!', 'muscleGroup' => 'text', 'exercises' => 'text', 'note' => 'text'],
        // Only what the person wrote down: amounts are texts because nothing is calculated from them.
        'protocol' => ['product' => 'text!', 'weeklyAmount' => 'text', 'concentration' => 'text', 'days' => 'weekdays', 'note' => 'text'],
    ];

    /**
     * @return array{externalId: string, date: string, time: ?string, measures: array<string, float>, payload: array<string, string>}
     */
    public static function entry(mixed $item, \DateTimeZone $timezone): array
    {
        self::fields($item, ['externalId', 'date', 'time', 'measures', 'glucose', ...self::TEXTS]);

        $date = self::date($item['date'] ?? null, 'date') ?? throw new \InvalidArgumentException('date is required');
        if ($date < '2000-01-01' || $date > (new \DateTimeImmutable('now', $timezone))->format('Y-m-d')) {
            throw new \InvalidArgumentException('date is out of range');
        }
        $time = $item['time'] ?? null;
        if ($time !== null && (!is_string($time) || preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $time) !== 1)) {
            throw new \InvalidArgumentException('time must be like 08:30');
        }

        $measures = [];
        $sent = $item['measures'] ?? [];
        if (!is_array($sent) || ($sent !== [] && array_is_list($sent))) {
            throw new \InvalidArgumentException('measures must be an object');
        }
        foreach ($sent as $type => $value) {
            if ($value !== null) {
                $measures[(string) $type] = self::measure((string) $type, $value);
            }
        }

        $payload = [];
        $glucose = $item['glucose'] ?? null;
        if (is_string($glucose) && is_numeric($number = str_replace(',', '.', trim($glucose)))) {
            $glucose = (float) $number;
        }
        if (is_int($glucose) || is_float($glucose)) {
            $measures['blood_glucose'] = self::measure('blood_glucose', $glucose);
        } elseif (($text = self::text($glucose, 'glucose')) !== null) {
            $payload['glucose'] = $text;
        }
        foreach (self::TEXTS as $field) {
            if (($text = self::text($item[$field] ?? null, $field)) !== null) {
                $payload[$field] = $text;
            }
        }
        if ($payload === [] && $measures === []) {
            throw new \InvalidArgumentException('The entry is empty');
        }

        return ['externalId' => self::id($item['externalId'] ?? null, 'externalId'), 'date' => $date, 'time' => $time, 'measures' => $measures, 'payload' => $payload];
    }

    /**
     * @return array{externalId: string, type: string, validFrom: ?string, validTo: ?string, payload: array<string, mixed>}
     */
    public static function plan(mixed $plan): array
    {
        self::fields($plan, ['externalId', 'type', 'name', 'validFrom', 'validTo', 'items']);
        $type = $plan['type'] ?? null;
        if (!in_array($type, self::PLANS, true)) {
            throw new \InvalidArgumentException('type must be one of: ' . implode(', ', self::PLANS));
        }
        $from = self::date($plan['validFrom'] ?? null, 'validFrom');
        $to = self::date($plan['validTo'] ?? null, 'validTo');
        if ($from !== null && $to !== null && $to < $from) {
            throw new \InvalidArgumentException('validTo must not be before validFrom');
        }
        $items = $plan['items'] ?? null;
        if (!is_array($items) || !array_is_list($items) || $items === [] || count($items) > self::MAX_PLAN_ITEMS) {
            throw new \InvalidArgumentException(sprintf('items must be a list of 1 to %d items', self::MAX_PLAN_ITEMS));
        }

        return [
            'externalId' => self::id($plan['externalId'] ?? null, 'externalId'),
            'type' => $type,
            'validFrom' => $from,
            'validTo' => $to,
            'payload' => [
                'name' => self::text($plan['name'] ?? null, 'name', 255),
                'items' => array_map(static fn (mixed $item): array => self::planItem($type, $item), $items),
            ],
        ];
    }

    public static function id(mixed $value, string $field): string
    {
        if (!is_string($value) || preg_match('/^[\x21-\x7e]{1,120}$/D', $value) !== 1) {
            throw new \InvalidArgumentException(sprintf('%s is required: up to 120 characters, without spaces or accents', $field));
        }

        return $value;
    }

    public static function date(mixed $value, string $field): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $date = is_string($value) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new \InvalidArgumentException(sprintf('%s must be a date, like 2026-12-31', $field));
        }

        return $value;
    }

    private static function measure(string $type, mixed $value): float
    {
        try {
            $type = HealthMetricCatalog::normalizeType($type);
        } catch (\InvalidArgumentException) {
            throw new \InvalidArgumentException('measures has an unknown type');
        }
        if (HealthMetricCatalog::isCumulative($type)) {
            throw new \InvalidArgumentException(sprintf('%s does not belong in measures', $type));
        }
        $number = HealthMetricCatalog::normalizeValue($type, $value);
        if ($number <= 0) {
            throw new \InvalidArgumentException(sprintf('%s must be greater than zero', $type));
        }

        return $number;
    }

    private static function planItem(string $type, mixed $item): array
    {
        $fields = self::ITEMS[$type];
        self::fields($item, array_keys($fields));
        $clean = [];
        foreach ($fields as $field => $rule) {
            $value = $item[$field] ?? null;
            $value = match (rtrim($rule, '!')) {
                'text' => self::text($value, $field),
                'number' => self::number($value, $field),
                'weekday' => $value === null ? null : self::weekday($value, $field),
                'weekdays' => self::weekdays($value, $field),
                'base' => in_array($value, [null, '100g', '100ml'], true) ? $value : throw new \InvalidArgumentException('base must be 100g or 100ml'),
            };
            if ($value === null && str_ends_with($rule, '!')) {
                throw new \InvalidArgumentException(sprintf('%s is required in every item', $field));
            }
            $clean[$field] = $value;
        }

        return $clean;
    }

    private static function text(mixed $value, string $field, int $max = self::MAX_TEXT): ?string
    {
        if ($value === null) {
            return null;
        }
        if (!is_string($value)) {
            throw new \InvalidArgumentException(sprintf('%s must be a text', $field));
        }
        $text = trim($value);
        if (mb_strlen($text) > $max) {
            throw new \InvalidArgumentException(sprintf('%s must have at most %d characters', $field, $max));
        }

        return $text === '' ? null : $text;
    }

    private static function number(mixed $value, string $field): int|float|null
    {
        if ($value !== null && ((!is_int($value) && !is_float($value)) || $value < 0 || $value > 1000000)) {
            throw new \InvalidArgumentException(sprintf('%s must be a number', $field));
        }

        return $value;
    }

    private static function weekday(mixed $value, string $field): int
    {
        return is_int($value) && $value >= 1 && $value <= 7
            ? $value
            : throw new \InvalidArgumentException(sprintf('%s must be from 1 (Monday) to 7', $field));
    }

    private static function weekdays(mixed $value, string $field): array
    {
        if ($value !== null && (!is_array($value) || !array_is_list($value))) {
            throw new \InvalidArgumentException(sprintf('%s must be a list', $field));
        }

        return array_values(array_unique(array_map(static fn (mixed $day): int => self::weekday($day, $field), $value ?? [])));
    }

    private static function fields(mixed $item, array $accepted): void
    {
        if (!is_array($item) || ($item !== [] && array_is_list($item))) {
            throw new \InvalidArgumentException('Each item must be an object');
        }
        if (array_diff(array_keys($item), $accepted) !== []) {
            // Not listed: a spreadsheet column name may itself be private.
            throw new \InvalidArgumentException('Unknown field. Accepted: ' . implode(', ', $accepted));
        }
    }
}
