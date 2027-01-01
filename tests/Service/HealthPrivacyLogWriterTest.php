<?php

namespace ControleOnline\Tests\Service;

use ControleOnline\Entity\HealthDeviceReport;
use ControleOnline\Entity\HealthMetric;
use ControleOnline\Entity\People;
use ControleOnline\Service\HealthPrivacyLogWriter;
use ControleOnline\Service\SystemLogConfigService;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;

class HealthPrivacyLogWriterTest extends TestCase
{
    public function testHealthValuesNeverReachTheAuditLogAndTheRestStillDoes(): void
    {
        if (!class_exists(SystemLogConfigService::class)) {
            self::markTestSkipped('controleonline/common is provided by api-community.');
        }

        $statements = [];
        $connection = $this->createStub(Connection::class);
        $connection->method('quoteIdentifier')->willReturnArgument(0);
        $connection->method('executeStatement')->willReturnCallback(static function (string $sql, array $values) use (&$statements): int {
            $statements[] = $values;

            return 1;
        });
        $config = $this->createStub(SystemLogConfigService::class);
        $config->method('shouldPersist')->willReturn(true);
        $writer = new HealthPrivacyLogWriter($connection, new TokenStorage(), $config);

        self::assertSame(1, $writer->writeMany([
            ['type' => 'entity', 'action' => 'insert', 'class' => HealthMetric::class, 'row' => 1, 'payload' => ['value' => 82.4]],
            ['type' => 'entity', 'action' => 'update', 'class' => People::class, 'row' => 2, 'payload' => []],
        ]));
        self::assertCount(1, $statements);
        self::assertStringNotContainsString('82.4', json_encode($statements));
        self::assertFalse($writer->write('entity', 'delete', HealthMetric::class, 1, ['value' => 82.4]));
        self::assertFalse($writer->write('entity', 'insert', HealthDeviceReport::class, 1, ['report' => '{}']));
    }
}
