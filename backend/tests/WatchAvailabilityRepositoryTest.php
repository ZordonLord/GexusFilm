<?php

declare(strict_types=1);

namespace App\Tests;

use App\Database;
use App\Repository\WatchAvailabilityRepository;
use App\Watch\WatchAvailabilityStatus;
use PDO;
use PHPUnit\Framework\TestCase;
use Throwable;

final class WatchAvailabilityRepositoryTest extends TestCase
{
    private ?PDO $pdo = null;
    private int $tmdbId = 0;

    protected function setUp(): void
    {
        parent::setUp();

        try {
            $this->pdo = Database::connect();
            if ($this->pdo->query("SELECT to_regclass('public.watch_availability_checks')")->fetchColumn() === null) {
                self::markTestSkipped('Migration 016_watch_availability_checks.sql is not applied.');
            }
            $pending = (int) $this->pdo->query("SELECT COUNT(*) FROM watch_availability_checks WHERE status = 'pending'")->fetchColumn();
            if ($pending > 0) {
                self::markTestSkipped('Other pending watch availability rows exist in the integration database.');
            }
            $this->tmdbId = 1_900_000_000 + random_int(1, 50_000_000);
        } catch (Throwable) {
            self::markTestSkipped('PostgreSQL integration database is not available.');
        }
    }

    protected function tearDown(): void
    {
        if ($this->pdo !== null && $this->tmdbId > 0) {
            $statement = $this->pdo->prepare(
                "DELETE FROM watch_availability_checks
                 WHERE media_type = 'movie' AND tmdb_id = :id AND region = 'RU'",
            );
            $statement->execute(['id' => $this->tmdbId]);
        }

        parent::tearDown();
    }

    public function testEnqueueClaimCompleteAndRequeueExpired(): void
    {
        assert($this->pdo !== null);
        $repository = new WatchAvailabilityRepository($this->pdo);

        self::assertSame(2, $repository->enqueueDue('movie', $this->tmdbId, 'RU', ['wink', 'kinopoisk'], 100));
        self::assertSame(0, $repository->enqueueDue('movie', $this->tmdbId, 'RU', ['wink'], 100));

        $checks = $repository->findForMedia('movie', $this->tmdbId, 'RU');
        self::assertSame(WatchAvailabilityStatus::PENDING, $checks['wink']['status']);
        self::assertSame(WatchAvailabilityStatus::PENDING, $checks['kinopoisk']['status']);

        $claimed = array_values(array_filter(
            $repository->claimDue(10),
            fn (array $entry): bool => $entry['tmdb_id'] === $this->tmdbId,
        ));
        self::assertCount(2, $claimed);
        self::assertSame('checking', $repository->findForMedia('movie', $this->tmdbId, 'RU')['wink']['status']);

        $wink = array_values(array_filter($claimed, fn (array $entry): bool => $entry['provider_key'] === 'wink'))[0];
        $repository->complete(
            $wink['id'],
            WatchAvailabilityStatus::CONFIRMED,
            'https://wink.ru/film/123',
            'Бойцовский клуб 1999',
            100,
            WatchAvailabilityStatus::ttlSeconds(WatchAvailabilityStatus::CONFIRMED),
        );

        $checks = $repository->findForMedia('movie', $this->tmdbId, 'RU');
        self::assertSame(WatchAvailabilityStatus::CONFIRMED, $checks['wink']['status']);
        self::assertSame('https://wink.ru/film/123', $checks['wink']['found_url']);
        self::assertTrue($checks['wink']['fresh']);
        self::assertSame(0, $repository->enqueueDue('movie', $this->tmdbId, 'RU', ['wink'], 100));

        $this->pdo->prepare(
            "UPDATE watch_availability_checks SET expires_at = NOW() - INTERVAL '1 minute'
             WHERE media_type = 'movie' AND tmdb_id = :id AND provider_key = 'wink'",
        )->execute(['id' => $this->tmdbId]);

        self::assertSame(1, $repository->enqueueDue('movie', $this->tmdbId, 'RU', ['wink'], 100));
        self::assertSame('pending', $repository->findForMedia('movie', $this->tmdbId, 'RU')['wink']['status']);
    }

    public function testRecoversStaleCheckingRows(): void
    {
        assert($this->pdo !== null);
        $repository = new WatchAvailabilityRepository($this->pdo);
        $repository->enqueueDue('movie', $this->tmdbId, 'RU', ['wink'], 100);
        $claim = array_values(array_filter(
            $repository->claimDue(10),
            fn (array $entry): bool => $entry['tmdb_id'] === $this->tmdbId,
        ))[0];

        $this->pdo->prepare(
            "UPDATE watch_availability_checks SET locked_at = NOW() - INTERVAL '10 minutes' WHERE id = :id",
        )->execute(['id' => $claim['id']]);

        self::assertGreaterThanOrEqual(1, $repository->recoverStaleLocks(300));
        self::assertSame('pending', $repository->findForMedia('movie', $this->tmdbId, 'RU')['wink']['status']);
    }
}
