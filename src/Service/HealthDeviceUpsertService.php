<?php

namespace ControleOnline\Service;

use ControleOnline\Entity\HealthDevice;
use ControleOnline\Entity\People;
use Doctrine\ORM\EntityManagerInterface;

class HealthDeviceUpsertService
{
    public function __construct(private readonly EntityManagerInterface $manager)
    {
    }

    public function upsert(People $people, array $payload): HealthDevice
    {
        $provider = strtolower(trim((string) ($payload['provider'] ?? '')));
        if (!in_array($provider, HealthDevice::PROVIDERS, true)) {
            throw new \InvalidArgumentException(sprintf('Unknown device provider "%s"', $provider));
        }

        $identifier = trim((string) ($payload['identifier'] ?? ''));
        if ($identifier === '' || mb_strlen($identifier) > 191) {
            throw new \InvalidArgumentException('Device identifier is required (max 191 chars)');
        }

        $kind = strtolower(trim((string) ($payload['kind'] ?? 'other')));
        if (!in_array($kind, HealthDevice::KINDS, true)) {
            throw new \InvalidArgumentException(sprintf('Unknown device kind "%s"', $kind));
        }

        $device = $this->manager->getRepository(HealthDevice::class)->findOneBy([
            'people' => $people,
            'provider' => $provider,
            'identifier' => $identifier,
        ]);

        if ($device instanceof HealthDevice && !$device->isActive()) {
            throw new \InvalidArgumentException('Device is paused by the user');
        }

        if (!$device instanceof HealthDevice) {
            $device = (new HealthDevice())
                ->setPeople($people)
                ->setProvider($provider)
                ->setIdentifier($identifier)
                ->setName($this->text($payload['name'] ?? null, 120));
            $this->manager->persist($device);
        }

        return $device
            ->setKind($kind)
            ->setBrand($this->text($payload['brand'] ?? null, 80) ?? $device->getBrand())
            ->setModel($this->text($payload['model'] ?? null, 80) ?? $device->getModel())
            ->setHandler($this->text($payload['handler'] ?? null, 64) ?? $device->getHandler())
            ->setLastSyncAt(new \DateTimeImmutable());
    }

    private function text(mixed $value, int $max): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }

        $text = trim((string) $value);

        return $text === '' ? null : mb_substr($text, 0, $max);
    }
}
