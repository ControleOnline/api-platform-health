<?php

namespace ControleOnline\Controller;

use ControleOnline\Service\HealthCommandService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('IS_AUTHENTICATED_FULLY')]
class CreateHealthCommandAction
{
    public function __construct(private readonly HealthCommandService $commands)
    {
    }

    #[Route('/health_commands', name: 'health_commands_create', methods: ['POST'])]
    public function __invoke(Request $request): JsonResponse
    {
        $payload = json_decode((string) $request->getContent(), true);

        try {
            return new JsonResponse($this->commands->dispatch(is_array($payload) ? $payload : []), 202);
        } catch (HttpException $exception) {
            // The API's error page hides the message outside debug and the app needs to show it.
            return new JsonResponse(['error' => $exception->getMessage()], $exception->getStatusCode());
        }
    }
}
