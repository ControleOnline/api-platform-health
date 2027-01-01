<?php

namespace ControleOnline\Service;

/**
 * Canonical metric types. The unit is decided here, never by the client,
 * so values from different devices stay comparable (clients convert lb, min/h, etc.).
 */
final class HealthMetricCatalog
{
    /** Totals of a period, which need a start and an end. */
    private const CUMULATIVE = ['steps', 'distance', 'active_calories', 'total_calories', 'sleep_duration'];

    private const TYPES = [
        'weight' => ['kg', 500],
        'height' => ['m', 3],
        'bmi' => ['kg/m2', 200],
        'body_fat' => ['percent', 100],
        'muscle_mass' => ['kg', 500],
        'lean_body_mass' => ['kg', 500],
        'body_water_mass' => ['kg', 500],
        'bone_mass' => ['kg', 50],
        'visceral_fat' => ['index', 100],
        'impedance' => ['ohm', 5000],
        'basal_metabolic_rate' => ['kcal/day', 10000],
        'heart_rate' => ['bpm', 300],
        'resting_heart_rate' => ['bpm', 300],
        'heart_rate_variability' => ['ms', 1000],
        'oxygen_saturation' => ['percent', 100],
        'respiratory_rate' => ['rpm', 100],
        'blood_pressure_systolic' => ['mmHg', 300],
        'blood_pressure_diastolic' => ['mmHg', 300],
        'body_temperature' => ['celsius', 45],
        'steps' => ['count', 200000],
        'distance' => ['m', 500000],
        'active_calories' => ['kcal', 20000],
        'total_calories' => ['kcal', 30000],
        'sleep_duration' => ['min', 1440],
        'blood_glucose' => ['mg/dL', 2000],
        // Physical assessment: circumferences...
        'neck' => ['cm', 300],
        'shoulders' => ['cm', 300],
        'chest' => ['cm', 300],
        'waist' => ['cm', 300],
        'abdomen' => ['cm', 300],
        'hip' => ['cm', 300],
        'biceps' => ['cm', 300],
        'biceps_left' => ['cm', 300],
        'biceps_right' => ['cm', 300],
        'forearm' => ['cm', 300],
        'forearm_left' => ['cm', 300],
        'forearm_right' => ['cm', 300],
        'thigh' => ['cm', 300],
        'thigh_left' => ['cm', 300],
        'thigh_right' => ['cm', 300],
        'calf' => ['cm', 300],
        'calf_left' => ['cm', 300],
        'calf_right' => ['cm', 300],
        // ...and skinfolds.
        'skinfold_biceps' => ['mm', 150],
        'skinfold_triceps' => ['mm', 150],
        'skinfold_subscapular' => ['mm', 150],
        'skinfold_chest' => ['mm', 150],
        'skinfold_midaxillary' => ['mm', 150],
        'skinfold_suprailiac' => ['mm', 150],
        'skinfold_abdominal' => ['mm', 150],
        'skinfold_thigh' => ['mm', 150],
        'skinfold_calf' => ['mm', 150],
    ];

    public static function types(): array
    {
        return array_keys(self::TYPES);
    }

    public static function isCumulative(string $type): bool
    {
        return in_array($type, self::CUMULATIVE, true);
    }

    public static function unitFor(string $type): string
    {
        return self::definition($type)[0];
    }

    public static function normalizeType(mixed $type): string
    {
        $normalized = is_scalar($type) ? strtolower(trim((string) $type)) : '';
        self::definition($normalized);

        return $normalized;
    }

    public static function normalizeValue(string $type, mixed $value): float
    {
        [, $max] = self::definition($type);

        if (!is_int($value) && !is_float($value) && !(is_string($value) && is_numeric($value))) {
            throw new \InvalidArgumentException(sprintf('Value for "%s" must be numeric', $type));
        }

        $number = (float) $value;
        if (!is_finite($number) || $number < 0 || $number > $max) {
            throw new \InvalidArgumentException(sprintf('Value for "%s" must be between 0 and %s', $type, $max));
        }

        return $number;
    }

    private static function definition(string $type): array
    {
        if (!isset(self::TYPES[$type])) {
            throw new \InvalidArgumentException('Unknown health metric type');
        }

        return self::TYPES[$type];
    }
}
