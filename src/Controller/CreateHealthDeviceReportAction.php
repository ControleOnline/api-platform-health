<?php

namespace ControleOnline\Controller;

use ControleOnline\Service\HealthDeviceReportService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('IS_AUTHENTICATED_FULLY')]
class CreateHealthDeviceReportAction
{
    public function __construct(private readonly HealthDeviceReportService $reports)
    {
    }

    #[Route('/health_device_reports', name: 'health_device_reports_create', methods: ['POST'])]
    public function __invoke(Request $request): JsonResponse
    {
        try {
            return new JsonResponse(['id' => $this->reports->store((string) $request->getContent())->getId()], 201);
        } catch (\LengthException $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], 413);
        } catch (\InvalidArgumentException $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], 400);
        }
    }
}
