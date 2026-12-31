<?php

namespace ControleOnline\Service;

use ControleOnline\Entity\People;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Android tokens the On Act app registered for a person, read from
 * device.metadata.pushTokens.act.android = {deviceToken, peopleId}.
 */
class HealthPushTokenFinder
{
    public const APP = 'act';

    public function __construct(private readonly EntityManagerInterface $manager)
    {
    }

    /**
     * @return list<string>
     */
    public function androidTokens(People $people): array
    {
        $peopleId = (int) $people->getId();
        if ($peopleId <= 0) {
            return [];
        }

        $rows = $this->manager->getConnection()->fetchFirstColumn(
            "SELECT metadata FROM device WHERE metadata LIKE :app",
            ['app' => '%"' . self::APP . '"%']
        );

        $tokens = [];
        foreach ($rows as $raw) {
            $entry = json_decode((string) $raw, true)['pushTokens'][self::APP]['android'] ?? null;
            $token = is_array($entry) ? trim((string) ($entry['deviceToken'] ?? '')) : '';
            if ($token !== '' && (int) ($entry['peopleId'] ?? 0) === $peopleId) {
                $tokens[$token] = true;
            }
        }

        return array_keys($tokens);
    }
}
