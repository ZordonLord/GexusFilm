<?php

declare(strict_types=1);

namespace App\Tests;

use PHPUnit\Framework\TestCase;

final class CorsConfigTest extends TestCase
{
    /** @var array<string, string|false> */
    private array $environment = [];

    /** @var array<string, mixed> */
    private array $server = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['APP_ENV', 'CORS_ALLOWED_ORIGINS', 'SESSION_COOKIE_SECURE'] as $key) {
            $this->environment[$key] = getenv($key);
        }
        $this->server = $_SERVER;

        putenv('APP_ENV=development');
        putenv('CORS_ALLOWED_ORIGINS');
        putenv('SESSION_COOKIE_SECURE=false');
        $_SERVER['HTTP_HOST'] = 'localhost';
        unset($_SERVER['HTTP_ORIGIN']);
    }

    protected function tearDown(): void
    {
        foreach ($this->environment as $key => $value) {
            $value === false ? putenv($key) : putenv($key . '=' . $value);
        }
        $_SERVER = $this->server;
        parent::tearDown();
    }

    public function testCorsMethodsIncludeCookieAuthWriteMethods(): void
    {
        $methods = cors_allowed_methods();

        foreach (['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'] as $method) {
            self::assertStringContainsString($method, $methods);
        }
    }

    public function testConfiguredOriginsAreTrimmedAndFiltered(): void
    {
        putenv('CORS_ALLOWED_ORIGINS=https://app.example, https://admin.example ,');

        self::assertSame(
            ['https://app.example', 'https://admin.example'],
            cors_allowed_origins(),
        );
    }

    public function testProductionDefaultsToNoCrossOriginAllowlist(): void
    {
        putenv('APP_ENV=production');
        putenv('CORS_ALLOWED_ORIGINS');

        self::assertSame([], cors_allowed_origins());
    }

    public function testSameOriginIsAllowedAndForeignOriginIsRejected(): void
    {
        putenv('APP_ENV=production');
        putenv('CORS_ALLOWED_ORIGINS');
        putenv('SESSION_COOKIE_SECURE=true');
        $_SERVER['HTTP_HOST'] = 'gexusfilm.net';

        self::assertTrue(is_allowed_request_origin('https://gexusfilm.net'));
        self::assertFalse(is_allowed_request_origin('https://evil.example'));
        self::assertFalse(is_allowed_request_origin('http://gexusfilm.net'));
    }

    public function testConfiguredOriginCanBeAllowedCrossOrigin(): void
    {
        putenv('APP_ENV=production');
        putenv('CORS_ALLOWED_ORIGINS=https://app.example');

        self::assertTrue(is_allowed_request_origin('https://app.example'));
        self::assertFalse(is_allowed_request_origin('https://other.example'));
    }

    public function testSecureCookieFlagCanBeForcedByEnvironment(): void
    {
        putenv('SESSION_COOKIE_SECURE=true');
        self::assertTrue(session_cookie_secure());

        putenv('SESSION_COOKIE_SECURE=false');
        self::assertFalse(session_cookie_secure());
    }
}
