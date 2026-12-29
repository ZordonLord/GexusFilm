<?php

declare(strict_types=1);

namespace App\Tests;

use App\Repository\WatchAvailabilityRepository;
use App\Service\WatchAvailabilityService;
use App\Watch\WatchAvailabilityStatus;
use PHPUnit\Framework\TestCase;

final class WatchAvailabilityServiceTest extends TestCase
{
    public function testReturnsAllProvidersAsUnverifiedWhenNoProbeEnabled(): void
    {
        $repository = $this->createMock(WatchAvailabilityRepository::class);
        $repository->expects(self::once())->method('findForMedia')->willReturn([]);
        $repository->expects(self::never())->method('enqueueDue');
        $service = new WatchAvailabilityService($repository, [], 300);

        $response = $service->getAvailability('movie', 550, 'RU');

        self::assertSame('ready', $response['status']);
        self::assertCount(14, $response['providers']);
        self::assertSame([], $response['pending']);
        self::assertSame(WatchAvailabilityStatus::UNVERIFIED, $response['providers'][0]['availability']);
        self::assertFalse($response['providers'][0]['probe_enabled']);
    }

    public function testEnqueuesOnlyEnabledProbeProvidersAndReturnsPending(): void
    {
        $pendingRow = $this->row('pending');
        $repository = $this->createMock(WatchAvailabilityRepository::class);
        $repository->expects(self::exactly(2))
            ->method('findForMedia')
            ->willReturnOnConsecutiveCalls([], ['wink' => $pendingRow]);
        $repository->expects(self::once())
            ->method('enqueueDue')
            ->with('movie', 550, 'RU', ['wink'], 300)
            ->willReturn(1);
        $service = new WatchAvailabilityService($repository, ['wink'], 300);

        $response = $service->getAvailability('movie', 550);

        self::assertSame('pending', $response['status']);
        self::assertSame(['wink'], $response['pending']);
        $wink = $this->provider($response, 'wink');
        self::assertSame(WatchAvailabilityStatus::PENDING, $wink['availability']);
        self::assertTrue($wink['probe_enabled']);
        self::assertSame('search', $wink['link_kind']);
        self::assertNull($wink['href']);
    }

    public function testHighlightedProviderExposesFoundUrlAndCheckedAt(): void
    {
        $repository = $this->createMock(WatchAvailabilityRepository::class);
        $repository->method('findForMedia')->willReturn([
            'wink' => $this->row(WatchAvailabilityStatus::CONFIRMED, 'https://wink.ru/film/123'),
        ]);
        $service = new WatchAvailabilityService($repository, ['wink'], 300);

        $response = $service->getAvailability('movie', 550);
        $wink = $this->provider($response, 'wink');

        self::assertSame('ready', $response['status']);
        self::assertSame(WatchAvailabilityStatus::CONFIRMED, $wink['availability']);
        self::assertSame('https://wink.ru/film/123', $wink['href']);
        self::assertSame('found', $wink['link_kind']);
        self::assertNotNull($wink['checked_at']);
        self::assertSame('site_search', $wink['source']);
    }

    public function testExpiredRowIsRequeuedWhenProbeEnabled(): void
    {
        $expiredRow = $this->row(WatchAvailabilityStatus::CONFIRMED, 'https://wink.ru/film/123', fresh: false);
        $freshPending = $this->row('pending');
        $repository = $this->createMock(WatchAvailabilityRepository::class);
        $repository->expects(self::exactly(2))
            ->method('findForMedia')
            ->willReturnOnConsecutiveCalls(['wink' => $expiredRow], ['wink' => $freshPending]);
        $repository->expects(self::once())->method('enqueueDue')->willReturn(1);
        $service = new WatchAvailabilityService($repository, ['wink'], 300);

        $response = $service->getAvailability('movie', 550);

        self::assertSame(['wink'], $response['pending']);
    }

    public function testDoesNotEnqueueWhenProbeDisabled(): void
    {
        $repository = $this->createMock(WatchAvailabilityRepository::class);
        $repository->method('findForMedia')->willReturn([]);
        $repository->expects(self::never())->method('enqueueDue');
        $service = new WatchAvailabilityService($repository, [], 300);

        $response = $service->getAvailability('movie', 550);

        self::assertSame([], $response['pending']);
    }

    /** @return array<string, mixed> */
    private function row(string $status, ?string $foundUrl = null, bool $fresh = true): array
    {
        return [
            'status' => $status,
            'found_url' => $foundUrl,
            'matched_title' => $foundUrl !== null ? 'Бойцовский клуб 1999' : null,
            'confidence' => $foundUrl !== null ? 100 : 0,
            'source' => 'site_search',
            'attempts' => 1,
            'checked_at' => $status === 'pending' ? null : '2026-12-29 12:00:00+00',
            'expires_at' => $fresh ? '2026-12-29 18:00:00+00' : '2026-12-29 11:00:00+00',
            'last_error' => null,
            'fresh' => $fresh,
        ];
    }

    /** @param array<string, mixed> $response @return array<string, mixed> */
    private function provider(array $response, string $key): array
    {
        foreach ($response['providers'] as $provider) {
            if ($provider['key'] === $key) {
                return $provider;
            }
        }

        self::fail('Provider not found: ' . $key);
    }
}
