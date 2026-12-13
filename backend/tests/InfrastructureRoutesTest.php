<?php

declare(strict_types=1);

namespace App\Tests;

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../src/routes.php';

final class InfrastructureRoutesTest extends TestCase
{
    public function testHealthIsAvailableWithoutCatalogControllers(): void
    {
        $router = \createRouter(false);

        ob_start();
        $router->dispatch('GET', '/api/health');
        $output = (string) ob_get_clean();

        self::assertSame(200, http_response_code());
        self::assertStringContainsString('"status":"ok"', $output);
        self::assertStringContainsString('"postgresql":"configured"', $output);
    }
}
