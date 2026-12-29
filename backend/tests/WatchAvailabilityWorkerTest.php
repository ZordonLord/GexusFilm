<?php

declare(strict_types=1);

namespace App\Tests;

use App\Repository\WatchAvailabilityRepository;
use App\Service\MovieService;
use App\Service\TvService;
use App\Watch\WatchAvailabilityStatus;
use App\Watch\WatchAvailabilityWorker;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class WatchAvailabilityWorkerTest extends TestCase
{
    public function testProcessesHtmlProbeAndStoresConfirmedResult(): void
    {
        $repository = $this->createMock(WatchAvailabilityRepository::class);
        $repository->expects(self::once())->method('recoverStaleLocks')->willReturn(0);
        $repository->expects(self::once())->method('claimDue')->with(20)->willReturn([[
            'id' => 17,
            'media_type' => 'movie',
            'tmdb_id' => 550,
            'region' => 'RU',
            'provider_key' => 'wink',
            'attempts' => 1,
        ]]);
        $repository->expects(self::once())
            ->method('complete')
            ->with(
                17,
                WatchAvailabilityStatus::CONFIRMED,
                'https://wink.ru/film/123',
                'Бойцовский клуб 1999, 131 мин',
                100,
                WatchAvailabilityStatus::ttlSeconds(WatchAvailabilityStatus::CONFIRMED),
                null,
            );

        $movieService = $this->createMock(MovieService::class);
        $movieService->expects(self::once())
            ->method('getMovieDetails')
            ->with(550)
            ->willReturn([
                'title' => 'Бойцовский клуб',
                'release_date' => '1999-10-15',
            ]);
        $tvService = $this->createMock(TvService::class);
        $tvService->expects(self::never())->method('getTvDetails');

        $client = new Client([
            'handler' => HandlerStack::create(new MockHandler([
                new Response(200, ['Content-Type' => 'text/html'], '<html><body><a href="/film/123">Бойцовский клуб 1999, 131 мин</a></body></html>'),
            ])),
        ]);

        $worker = new WatchAvailabilityWorker($repository, $movieService, $tvService, $client, ['wink'], 2, 0);
        $stats = $worker->runOnce(20);

        self::assertSame(1, $stats['claimed']);
        self::assertSame(0, $stats['recovered']);
        self::assertSame(['confirmed' => 1], $stats['results']);
    }

    public function testMarksUnknownWhenProviderProbeIsNotEnabled(): void
    {
        $repository = $this->createMock(WatchAvailabilityRepository::class);
        $repository->method('recoverStaleLocks')->willReturn(0);
        $repository->method('claimDue')->willReturn([[
            'id' => 18,
            'media_type' => 'movie',
            'tmdb_id' => 550,
            'region' => 'RU',
            'provider_key' => 'kinopoisk',
            'attempts' => 1,
        ]]);
        $repository->expects(self::once())
            ->method('complete')
            ->with(
                18,
                WatchAvailabilityStatus::UNKNOWN,
                null,
                null,
                0,
                WatchAvailabilityStatus::ttlSeconds(WatchAvailabilityStatus::UNKNOWN),
                'probe_unavailable',
            );

        $worker = new WatchAvailabilityWorker(
            $repository,
            $this->createMock(MovieService::class),
            $this->createMock(TvService::class),
            $this->createMock(\GuzzleHttp\ClientInterface::class),
            [],
            2,
            0,
        );
        $stats = $worker->runOnce(20);

        self::assertSame(['unknown' => 1], $stats['results']);
    }
}
