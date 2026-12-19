<?php

declare(strict_types=1);

namespace App\Tests;

use App\Exception\ServiceUnavailableException;
use App\Service\UmamiSsoService;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class UmamiSsoServiceTest extends TestCase
{
    private function service(MockHandler $mock, ?array &$history = null): UmamiSsoService
    {
        $stack = HandlerStack::create($mock);
        if ($history !== null) {
            $stack->push(Middleware::history($history));
        }

        return new UmamiSsoService(
            new Client(['handler' => $stack]),
            'http://umami.internal/analytics',
            'gexus-admin',
            'secret-password',
            '/analytics/',
        );
    }

    public function testLoginReturnsTokenOnlyForValidCredentials(): void
    {
        $history = [];
        $service = $this->service(new MockHandler([
            new Response(200, [], json_encode(['token' => 'umami-jwt-token'])),
        ]), $history);

        self::assertTrue($service->isConfigured());
        $result = $service->createSession();
        self::assertSame('umami-jwt-token', $result['token']);
        self::assertSame('/analytics/', $result['dashboard_url']);
        self::assertCount(1, $history);
        $request = $history[0]['request'];
        self::assertSame('POST', $request->getMethod());
        self::assertSame('http://umami.internal/analytics/api/auth/login', (string) $request->getUri());
        self::assertStringNotContainsString('secret-password', (string) $request->getUri());
        $body = json_decode((string) $request->getBody(), true);
        self::assertSame(['username' => 'gexus-admin', 'password' => 'secret-password'], $body);
    }

    public function testRejectedLoginFailsClosed(): void
    {
        $service = $this->service(new MockHandler([new Response(401, [], '{}')]));

        $this->expectException(ServiceUnavailableException::class);
        $service->createSession();
    }

    public function testTwoFactorRequirementFailsClosed(): void
    {
        $service = $this->service(new MockHandler([
            new Response(200, [], json_encode(['requiresTwoFactor' => true, 'token' => 'partial'])),
        ]));

        $this->expectException(ServiceUnavailableException::class);
        $service->createSession();
    }

    public function testUnconfiguredServiceIsRejected(): void
    {
        $service = new UmamiSsoService(null, '', '', '');

        self::assertFalse($service->isConfigured());
        $this->expectException(ServiceUnavailableException::class);
        $service->createSession();
    }
}
