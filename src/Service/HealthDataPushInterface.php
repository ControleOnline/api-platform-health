<?php

namespace ControleOnline\Service;

interface HealthDataPushInterface
{
    /**
     * Silent (data-only, high priority) push that wakes the app in the background.
     */
    public function send(string $deviceToken, array $data): void;
}
