<?php

namespace ControleOnline\Controller;

use ControleOnline\Service\HealthClock;
use ControleOnline\Service\HealthDailyTotalsService;
use ControleOnline\Service\HealthGoalService;
use ControleOnline\Service\HealthSummaryService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Always about the authenticated person; no person identifier is accepted.
 */
#[IsGranted('IS_AUTHENTICATED_FULLY')]
class HealthOverviewController
{
    private const PRIVATE_HEADERS = ['Cache-Control' => 'private, no-store'];

    public function __construct(
        private readonly HealthSummaryService $summaries,
        private readonly HealthGoalService $goals,
        private readonly HealthDailyTotalsService $dailyTotals,
    ) {
    }

    #[Route('/health_summary', name: 'health_summary', methods: ['GET'])]
    public function summary(Request $request): JsonResponse
    {
        return $this->respond(fn (): array => $this->summaries->summary(HealthClock::timezone($request->query->all()['tz'] ?? null)));
    }

    #[Route('/health_daily_totals', name: 'health_daily_totals', methods: ['GET'])]
    public function dailyTotals(Request $request): JsonResponse
    {
        $query = $request->query->all();

        return $this->respond(fn (): array => $this->dailyTotals->totals(
            $query['type'] ?? null,
            $query['from'] ?? null,
            $query['to'] ?? null,
            HealthClock::timezone($query['tz'] ?? null)
        ));
    }

    #[Route('/health_goals', name: 'health_goals_read', methods: ['GET'])]
    public function readGoals(): JsonResponse
    {
        return $this->respond(fn (): array => $this->goals->read());
    }

    #[Route('/health_goals', name: 'health_goals_update', methods: ['PUT'])]
    public function updateGoals(Request $request): JsonResponse
    {
        $payload = json_decode((string) $request->getContent(), true);

        return $this->respond(fn (): array => $this->goals->update(is_array($payload) ? $payload : []));
    }

    private function respond(callable $action): JsonResponse
    {
        try {
            return new JsonResponse($action(), 200, self::PRIVATE_HEADERS);
        } catch (\InvalidArgumentException $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], 400, self::PRIVATE_HEADERS);
        }
    }
}
