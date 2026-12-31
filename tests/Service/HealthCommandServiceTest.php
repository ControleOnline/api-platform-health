<?php

namespace ControleOnline\Tests\Service;

use ControleOnline\Entity\People;
use ControleOnline\Service\HealthCommandService;
use ControleOnline\Service\HealthCurrentPeople;
use ControleOnline\Service\HealthDataPushInterface;
use ControleOnline\Service\HealthPushTokenFinder;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class HealthCommandServiceTest extends TestCase
{
    private array $sent = [];

    public function testSendsSilentCommandToEveryPhoneOfThePerson(): void
    {
        $result = $this->service(['phone-a', 'phone-b'])->dispatch(['command' => ' Scale_Read ']);

        self::assertSame('scale_read', $result['command']);
        self::assertSame(2, $result['devices']);
        self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $result['requestId']);
        self::assertSame(['phone-a', 'phone-b'], array_column($this->sent, 0));
        $data = $this->sent[0][1];
        self::assertSame('health_command', $data['type']);
        self::assertSame('scale_read', $data['command']);
        self::assertSame($result['requestId'], $data['requestId']);
        self::assertNotFalse(\DateTimeImmutable::createFromFormat(\DateTimeInterface::ATOM, $data['requestedAt']));
    }

    public function testUnknownCommandIsRejected(): void
    {
        $this->expectException(BadRequestHttpException::class);
        $this->service(['phone-a'])->dispatch(['command' => 'open_door']);
    }

    public function testNoPhoneConnectedIsAConflict(): void
    {
        $this->expectException(ConflictHttpException::class);
        $this->expectExceptionMessage('Nenhum celular com o On Act conectado.');
        $this->service([])->dispatch(['command' => 'watch_sync']);
    }

    public function testOneFailingPhoneDoesNotBlockTheOthers(): void
    {
        $result = $this->service(['broken', 'phone-b'])->dispatch(['command' => 'watch_sync']);

        self::assertSame(1, $result['devices']);
    }

    public function testAllPhonesFailingIsBadGateway(): void
    {
        try {
            $this->service(['broken'])->dispatch(['command' => 'watch_sync']);
            self::fail('Expected HttpException');
        } catch (HttpException $exception) {
            self::assertSame(502, $exception->getStatusCode());
        }
    }

    private function service(array $tokens): HealthCommandService
    {
        $this->sent = [];
        $currentPeople = $this->createStub(HealthCurrentPeople::class);
        $currentPeople->method('get')->willReturn($this->createStub(People::class));
        $finder = $this->createStub(HealthPushTokenFinder::class);
        $finder->method('androidTokens')->willReturn($tokens);

        $push = new class ($this->sent) implements HealthDataPushInterface {
            public function __construct(private array &$sent)
            {
            }

            public function send(string $deviceToken, array $data): void
            {
                if ($deviceToken === 'broken') {
                    throw new \RuntimeException('UNREGISTERED');
                }
                $this->sent[] = [$deviceToken, $data];
            }
        };

        return new HealthCommandService($currentPeople, $finder, $push);
    }
}
