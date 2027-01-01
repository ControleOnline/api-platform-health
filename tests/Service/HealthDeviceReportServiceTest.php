<?php

namespace ControleOnline\Tests\Service;

use ControleOnline\Entity\HealthDeviceReport;
use ControleOnline\Entity\People;
use ControleOnline\Repository\HealthDeviceReportRepository;
use ControleOnline\Service\HealthCurrentPeople;
use ControleOnline\Service\HealthDeviceReportService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class HealthDeviceReportServiceTest extends TestCase
{
    private const VALID = ['identifier' => '02:00:00:00:00:01', 'appVersion' => '1.0.0', 'report' => ['services' => ['180d']]];

    public function testStoresForTheAuthenticatedPersonAndKeepsTheNewest(): void
    {
        $owner = new People();
        $report = $this->store(json_encode(self::VALID + ['name' => ' Relógio ', 'people' => 99, 'people_id' => 99]), $owner);

        self::assertSame($owner, $report->getPeople());
        self::assertSame('Relógio', $report->getName());
        self::assertNull($report->getModel());
        self::assertSame('{"services":["180d"]}', $report->getReport());
    }

    public function testEmptyObjectsAreKeptAsObjects(): void
    {
        self::assertSame('{"frames":{},"services":[]}', $this->store('{"identifier":"x","appVersion":"1","report":{"frames": {}, "services": []}}')->getReport());
    }

    public function testAcceptsExactlyTheLimit(): void
    {
        $report = ['f' => str_repeat('a', HealthDeviceReportService::MAX_BYTES - strlen('{"f":""}'))];

        self::assertSame(HealthDeviceReportService::MAX_BYTES, strlen($this->store(json_encode(['report' => $report] + self::VALID))->getReport()));
    }

    #[DataProvider('tooBig')]
    public function testRefusesAboveTheLimit(string $body): void
    {
        $this->expectException(\LengthException::class);
        $this->store($body);
    }

    public static function tooBig(): iterable
    {
        yield 'report' => [json_encode(['report' => ['f' => str_repeat('a', HealthDeviceReportService::MAX_BYTES)]] + self::VALID)];
        yield 'body' => [json_encode(self::VALID + ['other' => str_repeat('a', 3 * HealthDeviceReportService::MAX_BYTES)])];
    }

    #[DataProvider('invalid')]
    public function testRefusesInvalidWithoutRepeatingWhatWasSent(string $body): void
    {
        try {
            $this->store($body);
            self::fail('Accepted');
        } catch (\InvalidArgumentException $exception) {
            self::assertStringNotContainsString('secret', $exception->getMessage());
        }
    }

    public static function invalid(): iterable
    {
        yield 'not JSON' => ['secret'];
        yield 'report as text' => [json_encode(['report' => 'secret'] + self::VALID)];
        yield 'report as list' => [json_encode(['report' => ['secret']] + self::VALID)];
        yield 'no identifier' => [json_encode(['identifier' => ' '] + self::VALID)];
        yield 'no version' => [json_encode(['appVersion' => null] + self::VALID)];
        yield 'identifier as object' => [json_encode(['identifier' => ['secret' => 1]] + self::VALID)];
        yield 'long model' => [json_encode(self::VALID + ['model' => str_repeat('secret', 20)])];
    }

    private function store(string $body, People $owner = new People()): HealthDeviceReport
    {
        $repository = $this->createMock(HealthDeviceReportRepository::class);
        $repository->expects(self::atMost(1))->method('keepNewest')->with($owner, 20);
        $current = $this->createStub(HealthCurrentPeople::class);
        $current->method('get')->willReturn($owner);

        return (new HealthDeviceReportService($this->createStub(EntityManagerInterface::class), $repository, $current))->store($body);
    }
}
