<?php

namespace ControleOnline\Tests\Service;

use ControleOnline\Entity\HealthDevice;
use ControleOnline\Entity\People;
use ControleOnline\Service\HealthDeviceUpsertService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;

class HealthDeviceUpsertServiceTest extends TestCase
{
    public function testTwoEqualWatchesStaySeparateAndKeepTheNameThePersonGave(): void
    {
        $people = new People();
        $stored = [];
        $repository = $this->createStub(EntityRepository::class);
        $repository->method('findOneBy')->willReturnCallback(static function (array $criteria) use (&$stored): ?HealthDevice {
            foreach ($stored as $device) {
                if ([$device->getPeople(), $device->getProvider(), $device->getIdentifier()] === [$criteria['people'], $criteria['provider'], $criteria['identifier']]) {
                    return $device;
                }
            }

            return null;
        });
        $manager = $this->createStub(EntityManagerInterface::class);
        $manager->method('getRepository')->willReturn($repository);
        $manager->method('persist')->willReturnCallback(static function (HealthDevice $device) use (&$stored): void {
            $stored[] = $device;
        });
        $service = new HealthDeviceUpsertService($manager);
        $watch = static fn (string $address): array => ['provider' => 'ble', 'kind' => 'watch', 'identifier' => $address, 'name' => 'Smart Watch', 'model' => 'SW-1'];

        $first = $service->upsert($people, $watch('02:00:00:00:00:01'));
        $second = $service->upsert($people, $watch('02:00:00:00:00:02'));
        self::assertNotSame($first, $second);

        $first->setName('Preto'); // PUT /health_devices/{id}
        self::assertSame($first, $service->upsert($people, $watch('02:00:00:00:00:01')));
        self::assertSame(['Preto', 'Smart Watch'], [$first->getName(), $second->getName()]);
        self::assertCount(2, $stored);
    }
}
