<?php

declare(strict_types=1);

namespace App\Tests;

use App\Service\AnalyticsService;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class AnalyticsServiceTest extends TestCase
{
    private string $cachePath;

    protected function setUp(): void
    {
        $this->cachePath = sys_get_temp_dir() . '/gexusfilm-analytics-test-' . uniqid('', true) . '.json';

        putenv('UMAMI_API_URL=http://umami.test/analytics');
        putenv('UMAMI_WEBSITE_ID=site-id');
        putenv('UMAMI_API_KEY=test-key');
        putenv('ANALYTICS_TIMEZONE=Europe/Moscow');
    }

    protected function tearDown(): void
    {
        putenv('UMAMI_API_URL');
        putenv('UMAMI_WEBSITE_ID');
        putenv('UMAMI_API_KEY');
        putenv('ANALYTICS_TIMEZONE');

        if (is_file($this->cachePath)) {
            unlink($this->cachePath);
        }
    }

    public function testMapsUmamiStatsAndServesCachedValues(): void
    {
        $mock = new MockHandler([
            new Response(200, [], json_encode(['visitors' => 3])),
            new Response(200, [], json_encode(['visitors' => 12, 'pageviews' => 34])),
            new Response(200, [], json_encode(['visitors' => 120, 'pageviews' => 340])),
        ]);

        $service = new AnalyticsService(new Client(['handler' => HandlerStack::create($mock)]), $this->cachePath);
        $stats = $service->getPublicStats();

        self::assertTrue($stats['available']);
        self::assertSame(3, $stats['online']);
        self::assertSame(['visitors' => 12, 'pageviews' => 34], $stats['day']);
        self::assertSame(['visitors' => 120, 'pageviews' => 340], $stats['month']);
        self::assertFileExists($this->cachePath);

        $cachedService = new AnalyticsService(
            new Client(['handler' => HandlerStack::create(new MockHandler())]),
            $this->cachePath,
        );
        $cached = $cachedService->getPublicStats();

        self::assertSame($stats['online'], $cached['online']);
        self::assertSame($stats['day'], $cached['day']);
    }
}
