<?php

namespace ControleOnline\Controller;

use ControleOnline\Service\HealthSyncService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

class SyncHealthMetricsAction
{
    public function __construct(private readonly HealthSyncService $syncService)
    {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $payload = json_decode((string) $request->getContent(), true);
        if (!is_array($payload)) {
            return new JsonResponse(['error' => 'Invalid JSON body'], 400);
        }

        try {
            return new JsonResponse($this->syncService->sync($payload));
        } catch (\InvalidArgumentException $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], 400);
        }
    }
}
