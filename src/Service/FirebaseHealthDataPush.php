<?php

namespace ControleOnline\Service;

class FirebaseHealthDataPush implements HealthDataPushInterface
{
    // Long enough for a phone in Doze to wake up, short enough that a stale reading request is dropped.
    private const TTL_SECONDS = 600;

    public function __construct(private readonly FirebaseCloudMessagingService $fcm)
    {
    }

    public function send(string $deviceToken, array $data): void
    {
        $this->fcm->sendDataToToken($deviceToken, $data, self::TTL_SECONDS);
    }
}
