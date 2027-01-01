<?php

namespace ControleOnline\Service\ApiCatalog;

use ControleOnline\Entity\HealthDevice;
use ControleOnline\Service\HealthDailyTotalsService;
use ControleOnline\Service\HealthMetricCatalog;

/**
 * Health operations offered to AI clients connected by the user (app-community#2445): reading only, always the
 * authenticated person, so none of them takes a person identifier. Mutations are not declared on purpose.
 */
final class HealthApiCatalog implements ApiCatalogContributorInterface
{
    private const TIMEZONE = ['type' => 'string', 'description' => 'IANA timezone of the user, e.g. America/Sao_Paulo. Send it so that days start at the right time.'];

    public function endpoints(): array
    {
        return [
            'GET /health_summary' => self::endpoint(
                'HealthSummary',
                'The user\'s own health today (saúde): latest weight (peso) and change since the previous weighing, body composition (gordura, músculo, água, IMC), steps (passos), calories, distance, last night\'s sleep (sono), heart rate, last watch and scale sync, and goals. Null means not measured: never estimate it.',
                'saúde resumo hoje peso pesagem balança composição corporal gordura músculo passos calorias sono batimentos relógio',
                ['tz' => self::TIMEZONE],
            ),
            'GET /health_daily_totals' => self::endpoint(
                'HealthDailyTotals',
                'The user\'s own steps (passos), distance, calories or sleep (sono) per day, without counting phone and watch twice. At most ' . HealthDailyTotalsService::MAX_DAYS . ' days per call; null means nothing recorded.',
                'saúde histórico por dia semana mês passos caminhada distância calorias sono',
                [
                    'type' => ['type' => 'string', 'enum' => HealthDailyTotalsService::TYPES],
                    'from' => ['type' => 'string', 'format' => 'date', 'description' => 'First day, YYYY-MM-DD.'],
                    'to' => ['type' => 'string', 'format' => 'date', 'description' => 'Last day, YYYY-MM-DD, included.'],
                    'tz' => self::TIMEZONE,
                ],
                ['type', 'from', 'to'],
            ),
            'GET /health_metrics' => self::endpoint(
                'HealthMetric',
                'The user\'s own health measurements (medidas de saúde) of one type, newest first: history of weight (peso), body fat (gordura), heart rate, blood pressure (pressão), etc. Dates are UTC. Do not add up steps, calories, distance or sleep from here, devices overlap: use GET /health_daily_totals.',
                '',
                [
                    'type' => ['type' => 'string', 'enum' => HealthMetricCatalog::types()],
                    'measuredAt[after]' => ['type' => 'string', 'description' => 'From this instant on, ISO-8601 in UTC, e.g. 2026-12-01T03:00:00Z.'],
                    'measuredAt[before]' => ['type' => 'string', 'description' => 'Up to this instant, ISO-8601 in UTC.'],
                    'order[measuredAt]' => ['type' => 'string', 'enum' => ['desc', 'asc']],
                    'healthDevice' => ['type' => 'integer', 'description' => 'Only this device, id from GET /health_devices.'],
                ],
                ['type'],
            ),
            'GET /health_devices' => self::endpoint(
                'HealthDevice',
                'The user\'s own connected health devices (aparelhos): scale (balança), watch (relógio), band and Health Connect / Google Fit, with the last synchronization (última sincronização) of each, in UTC.',
                '',
                [
                    'kind' => ['type' => 'string', 'enum' => HealthDevice::KINDS],
                    'order[lastSyncAt]' => ['type' => 'string', 'enum' => ['desc', 'asc']],
                ],
            ),
            'GET /health_goals' => self::endpoint(
                'HealthGoals',
                'The user\'s own health goals (metas): weight in kg, steps and total calories per day. Null means no goal.',
                'saúde meta objetivo peso passos calorias',
            ),
        ];
    }

    private static function endpoint(string $resource, string $description, string $keywords, array $query = [], array $required = []): array
    {
        return ['area' => 'health'] + compact('resource', 'description', 'keywords', 'query', 'required');
    }
}
