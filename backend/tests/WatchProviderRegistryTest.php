<?php

declare(strict_types=1);

namespace App\Tests;

use App\Watch\WatchProviderRegistry;
use PHPUnit\Framework\TestCase;

final class WatchProviderRegistryTest extends TestCase
{
    public function testRegistryContainsExpandedRussianProviderList(): void
    {
        $providers = WatchProviderRegistry::forRegion('RU');
        $keys = array_column($providers, 'key');

        self::assertCount(14, $providers);
        foreach (['kinopoisk', 'ivi', 'okko', 'wink', 'kion', 'start', 'premier', 'amediateka', 'viju', 'tvoe', 'movix', 'smotreshka', 'tricolor', 'kino1tv'] as $key) {
            self::assertContains($key, $keys);
        }
    }

    public function testWinkIsHtmlProbeCandidateAndOthersAreSearchLinks(): void
    {
        $wink = WatchProviderRegistry::find('wink');
        $kinopoisk = WatchProviderRegistry::find('kinopoisk');

        self::assertNotNull($wink);
        self::assertNotNull($kinopoisk);
        self::assertSame('html', $wink['probe_type']);
        self::assertContains('wink.ru', $wink['allowed_hosts']);
        self::assertSame('search', $kinopoisk['probe_type']);
    }

    public function testPublicMetadataDoesNotExposeProbeInternals(): void
    {
        $provider = WatchProviderRegistry::find('wink');
        self::assertNotNull($provider);

        $metadata = WatchProviderRegistry::publicMetadata($provider);

        self::assertSame('wink', $metadata['key']);
        self::assertArrayHasKey('search_url', $metadata);
        self::assertArrayNotHasKey('probe_type', $metadata);
        self::assertArrayNotHasKey('allowed_hosts', $metadata);
    }

    public function testUnsupportedRegionReturnsEmptyList(): void
    {
        self::assertSame([], WatchProviderRegistry::forRegion('US'));
        self::assertFalse(WatchProviderRegistry::isSupportedRegion('US'));
        self::assertTrue(WatchProviderRegistry::isSupportedRegion('ru'));
    }
}
