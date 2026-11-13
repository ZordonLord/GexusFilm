<?php

declare(strict_types=1);

namespace App\Tests;

use App\Infrastructure\Security\CloudflareTurnstileVerifier;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class CloudflareTurnstileVerifierTest extends TestCase
{
    public function testAcceptsOnlySuccessfulSiteverifyResultForExpectedActionAndHostname(): void
    {
        $verifier = $this->createVerifier([
            new Response(200, [], json_encode([
                'success' => true,
                'action' => 'register',
                'hostname' => 'signup.example.test',
            ], JSON_THROW_ON_ERROR)),
        ]);

        self::assertTrue($verifier->verify('single-use-token', '192.0.2.10', 'register'));
    }

    public function testRejectsWrongActionAndHostname(): void
    {
        $wrongAction = $this->createVerifier([
            new Response(200, [], '{"success":true,"action":"login","hostname":"signup.example.test"}'),
        ]);
        $wrongHostname = $this->createVerifier([
            new Response(200, [], '{"success":true,"action":"register","hostname":"attacker.example"}'),
        ]);

        self::assertFalse($wrongAction->verify('token', '', 'register'));
        self::assertFalse($wrongHostname->verify('token', '', 'register'));
    }

    public function testRejectsSiteverifyErrorsAndOversizedTokens(): void
    {
        $verifier = $this->createVerifier([
            new Response(500, [], '{"success":true,"action":"register","hostname":"signup.example.test"}'),
        ]);

        self::assertFalse($verifier->verify('token', '', 'register'));
        self::assertFalse($verifier->verify(str_repeat('x', 2049), '', 'register'));
    }

    public function testRejectsSuccessfulTokenWhenNoHostnameAllowlistIsConfigured(): void
    {
        $verifier = new CloudflareTurnstileVerifier(
            new Client(['handler' => HandlerStack::create(new MockHandler([
                new Response(200, [], '{"success":true,"action":"register","hostname":"signup.example.test"}'),
            ]))]),
            'test-secret',
            [],
        );

        self::assertFalse($verifier->verify('token', '', 'register'));
    }

    /** @param list<Response> $responses */
    private function createVerifier(array $responses): CloudflareTurnstileVerifier
    {
        return new CloudflareTurnstileVerifier(
            new Client(['handler' => HandlerStack::create(new MockHandler($responses))]),
            'test-secret',
            ['signup.example.test'],
        );
    }
}
