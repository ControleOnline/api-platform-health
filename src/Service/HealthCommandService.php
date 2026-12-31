<?php

namespace ControleOnline\Service;

use Psr\Log\LoggerInterface;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Web asks the person's own phone to read the scale or sync the watch; the phone
 * runs it in the background and sends the result through /health_metrics/sync.
 */
class HealthCommandService
{
    public const COMMANDS = ['scale_read', 'watch_sync'];

    public function __construct(
        private readonly HealthCurrentPeople $currentPeople,
        private readonly HealthPushTokenFinder $tokens,
        private readonly HealthDataPushInterface $push,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * @return array{requestId: string, command: string, devices: int}
     */
    public function dispatch(array $payload): array
    {
        $command = strtolower(trim((string) ($payload['command'] ?? '')));
        if (!in_array($command, self::COMMANDS, true)) {
            throw new BadRequestHttpException(sprintf('command must be one of: %s', implode(', ', self::COMMANDS)));
        }

        $tokens = $this->tokens->androidTokens($this->currentPeople->get());
        if ($tokens === []) {
            throw new ConflictHttpException('Nenhum celular com o On Act conectado.');
        }

        $requestId = self::uuid();
        $data = [
            'type' => 'health_command',
            'command' => $command,
            'requestId' => $requestId,
            'requestedAt' => (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM),
        ];

        $delivered = 0;
        foreach ($tokens as $token) {
            try {
                $this->push->send($token, $data);
                $delivered++;
            } catch (\Throwable $exception) {
                $this->logger?->warning('Unable to send health command push.', [
                    'requestId' => $requestId,
                    'tokenHash' => hash('sha256', $token),
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        if ($delivered === 0) {
            throw new HttpException(502, 'Não foi possível enviar o comando ao celular.');
        }

        return ['requestId' => $requestId, 'command' => $command, 'devices' => $delivered];
    }

    private static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
