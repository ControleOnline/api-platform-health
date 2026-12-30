<?php

namespace ControleOnline\Controller;

use ControleOnline\Service\HealthCommandService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_HUMAN')]
class CreateHealthCommandAction
{
    public function __construct(private readonly HealthCommandService $commands)
    {
    }

    #[Route('/health_commands', name: 'health_commands_create', methods: ['POST'])]
    public function __invoke(Request $request): JsonResponse
    {
        $payload = json_decode((string) $request->getContent(), true);

        return new JsonResponse($this->commands->dispatch(is_array($payload) ? $payload : []), 202);
    }
}
