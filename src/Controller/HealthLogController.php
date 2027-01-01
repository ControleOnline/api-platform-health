<?php

namespace ControleOnline\Controller;

use ControleOnline\Service\HealthLogService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Always about the authenticated person; no person identifier is accepted. Not declared in the API catalog, so
 * it is out of reach of the MCP.
 */
#[IsGranted('IS_AUTHENTICATED_FULLY')]
class HealthLogController
{
    private const PRIVATE_HEADERS = ['Cache-Control' => 'private, no-store'];
    private const MAX_BODY_BYTES = 1048576;

    public function __construct(private readonly HealthLogService $log)
    {
    }

    #[Route('/health_log', name: 'health_log_list', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        $query = $request->query->all();

        return $this->respond(fn (): array => $this->log->list($query['from'] ?? null, $query['to'] ?? null, $query['page'] ?? null, $query['itemsPerPage'] ?? null));
    }

    #[Route('/health_log/{id}', name: 'health_log_read', requirements: ['id' => '\d{1,9}'], methods: ['GET'])]
    public function read(int $id): JsonResponse
    {
        return $this->respond(fn (): ?array => $this->log->read($id));
    }

    #[Route('/health_log', name: 'health_log_save', methods: ['POST'])]
    public function save(Request $request): JsonResponse
    {
        return $this->respond(fn (): array => $this->log->save($this->body($request)));
    }

    #[Route('/health_log/{id}', name: 'health_log_delete', requirements: ['id' => '\d{1,9}'], methods: ['DELETE'])]
    public function delete(int $id): JsonResponse
    {
        return $this->respond(fn (): ?array => $this->log->delete($id, false) ? [] : null, 204);
    }

    #[Route('/health_plans', name: 'health_plans_list', methods: ['GET'])]
    public function plans(Request $request): JsonResponse
    {
        $query = $request->query->all();

        return $this->respond(fn (): array => $this->log->plans($query['type'] ?? null, $query['date'] ?? null));
    }

    #[Route('/health_plans', name: 'health_plans_save', methods: ['POST'])]
    public function savePlans(Request $request): JsonResponse
    {
        return $this->respond(fn (): array => $this->log->savePlans($this->body($request)));
    }

    #[Route('/health_plans/{id}', name: 'health_plans_delete', requirements: ['id' => '\d{1,9}'], methods: ['DELETE'])]
    public function deletePlan(int $id): JsonResponse
    {
        return $this->respond(fn (): ?array => $this->log->delete($id, true) ? [] : null, 204);
    }

    #[Route('/health_imports', name: 'health_imports_list', methods: ['GET'])]
    public function imports(): JsonResponse
    {
        return $this->respond(fn (): array => $this->log->imports());
    }

    #[Route('/health_imports/{importId}', name: 'health_imports_undo', requirements: ['importId' => '[^/]{1,120}'], methods: ['DELETE'])]
    public function undoImport(string $importId): JsonResponse
    {
        return $this->respond(fn (): ?array => $this->log->undoImport($importId));
    }

    private function body(Request $request): array
    {
        $content = (string) $request->getContent();
        if (strlen($content) > self::MAX_BODY_BYTES) {
            throw new \LengthException('The request is too big: send fewer items at a time');
        }
        $payload = json_decode($content, true);

        return is_array($payload) ? $payload : throw new \InvalidArgumentException('Invalid JSON body');
    }

    private function respond(callable $action, int $status = 200): JsonResponse
    {
        try {
            $result = $action();
        } catch (\LengthException $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], 413, self::PRIVATE_HEADERS);
        } catch (\InvalidArgumentException $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], 400, self::PRIVATE_HEADERS);
        }

        return match (true) {
            $result === null => new JsonResponse(['error' => 'Not found'], 404, self::PRIVATE_HEADERS),
            $status === 204 => new JsonResponse(null, 204, self::PRIVATE_HEADERS),
            default => new JsonResponse($result, $status, self::PRIVATE_HEADERS),
        };
    }
}
