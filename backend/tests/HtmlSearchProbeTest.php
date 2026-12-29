<?php

declare(strict_types=1);

namespace App\Tests;

use App\Watch\HtmlSearchProbe;
use App\Watch\WatchAvailabilityStatus;
use App\Watch\WatchProviderRegistry;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class HtmlSearchProbeTest extends TestCase
{
    public function testFindsTitleAndYearOnProviderPage(): void
    {
        $result = $this->probe(
            new Response(200, ['Content-Type' => 'text/html; charset=utf-8'], '<html><body><a href="/film/123">Бойцовский клуб 1999, 131 мин</a></body></html>'),
        );

        self::assertSame(WatchAvailabilityStatus::CONFIRMED, $result['status']);
        self::assertSame('https://wink.ru/film/123', $result['found_url']);
        self::assertSame(100, $result['confidence']);
    }

    public function testReturnsPossibleWhenYearIsMissing(): void
    {
        $result = $this->probe(
            new Response(200, ['Content-Type' => 'text/html'], '<html><body><a href="https://wink.ru/film/123">Бойцовский клуб</a></body></html>'),
        );

        self::assertSame(WatchAvailabilityStatus::POSSIBLE, $result['status']);
        self::assertSame('https://wink.ru/film/123', $result['found_url']);
        self::assertSame(70, $result['confidence']);
    }

    public function testReturnsNotFoundWhenTitleIsMissing(): void
    {
        $result = $this->probe(
            new Response(200, ['Content-Type' => 'text/html'], '<html><body><a href="/film/2">Другой фильм 1999</a></body></html>'),
        );

        self::assertSame(WatchAvailabilityStatus::NOT_FOUND, $result['status']);
        self::assertNull($result['found_url']);
    }

    public function testIgnoresLinksToForeignHosts(): void
    {
        $result = $this->probe(
            new Response(200, ['Content-Type' => 'text/html'], '<html><body><a href="https://evil.example/film/123">Бойцовский клуб 1999</a></body></html>'),
        );

        self::assertSame(WatchAvailabilityStatus::NOT_FOUND, $result['status']);
        self::assertNull($result['found_url']);
    }

    public function testMapsForbiddenAndTooManyRequestsToBlocked(): void
    {
        self::assertSame(
            WatchAvailabilityStatus::BLOCKED,
            $this->probe(new Response(403, ['Content-Type' => 'text/html'], '<html></html>'))['status'],
        );
        self::assertSame(
            WatchAvailabilityStatus::BLOCKED,
            $this->probe(new Response(429, ['Content-Type' => 'text/html'], '<html></html>'))['status'],
        );
    }

    public function testMapsUnexpectedResponseToUnknown(): void
    {
        self::assertSame(
            WatchAvailabilityStatus::UNKNOWN,
            $this->probe(new Response(500, ['Content-Type' => 'text/html'], '<html></html>'))['status'],
        );
        self::assertSame(
            WatchAvailabilityStatus::UNKNOWN,
            $this->probe(new Response(200, ['Content-Type' => 'application/json'], '{}'))['status'],
        );
    }

    private function probe(Response $response): array
    {
        $client = new Client([
            'handler' => HandlerStack::create(new MockHandler([$response])),
        ]);
        $provider = WatchProviderRegistry::find('wink');
        self::assertNotNull($provider);

        return (new HtmlSearchProbe($client, 2))->probe($provider, [
            'title' => 'Бойцовский клуб',
            'release_date' => '1999-10-15',
        ]);
    }
}
