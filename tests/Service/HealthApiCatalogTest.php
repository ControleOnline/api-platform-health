<?php

namespace ControleOnline\Tests\Service;

use ControleOnline\Controller\HealthOverviewController;
use ControleOnline\Service\ApiCatalog\HealthApiCatalog;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Attribute\Route;

class HealthApiCatalogTest extends TestCase
{
    public function testOnlyReadsOfTheAuthenticatedPersonAreOffered(): void
    {
        $endpoints = (new HealthApiCatalog())->endpoints();

        self::assertSame(
            ['GET /health_summary', 'GET /health_daily_totals', 'GET /health_metrics', 'GET /health_devices', 'GET /health_goals'],
            array_keys($endpoints)
        );
        foreach ($endpoints as $endpoint) {
            self::assertArrayNotHasKey('write', $endpoint);
            self::assertSame([], preg_grep('/people|person|user|owner|company/i', array_keys($endpoint['query'])));
            self::assertSame([], array_diff($endpoint['required'], array_keys($endpoint['query'])));
        }
    }

    public function testDeclaredCustomEndpointsExist(): void
    {
        $routes = [];
        foreach ((new \ReflectionClass(HealthOverviewController::class))->getMethods() as $method) {
            foreach ($method->getAttributes(Route::class) as $attribute) {
                $routes[] = $attribute->getArguments()['methods'][0] . ' ' . $attribute->getArguments()[0];
            }
        }

        self::assertSame([], array_diff(['GET /health_summary', 'GET /health_daily_totals', 'GET /health_goals'], $routes));
    }
}
