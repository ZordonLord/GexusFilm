<?php

declare(strict_types=1);

namespace App\Tests;

use App\Database;
use App\Repository\MovieRepository;
use PDO;
use PHPUnit\Framework\TestCase;
use Throwable;

final class MovieRepositoryTest extends TestCase
{
    private ?PDO $pdo = null;
    private int $movieId = 0;
    private int $tvId = 0;

    protected function setUp(): void
    {
        parent::setUp();

        try {
            $this->pdo = Database::connect();
            if ($this->pdo->query("SELECT to_regclass('public.media_details')")->fetchColumn() === null) {
                self::markTestSkipped('Migration 013_media_details_cache.sql is not applied.');
            }
            $this->movieId = 1_500_000_000 + random_int(1, 200_000_000);
            $this->tvId = 1_800_000_001 + random_int(1, 200_000_000);
        } catch (Throwable) {
            self::markTestSkipped('PostgreSQL integration database is not available.');
        }
    }

    protected function tearDown(): void
    {
        if ($this->pdo !== null && $this->movieId > 0) {
            $delete = $this->pdo->prepare(
                'DELETE FROM media_details
                 WHERE (media_type = \'movie\' AND tmdb_id = :movie_id)
                    OR (media_type = \'tv\' AND tmdb_id = :tv_id)'
            );
            $delete->execute(['movie_id' => $this->movieId, 'tv_id' => $this->tvId]);

            $deleteMovies = $this->pdo->prepare(
                'DELETE FROM movies
                 WHERE (media_type = \'movie\' AND tmdb_id = :movie_id)
                    OR (media_type = \'tv\' AND tmdb_id = :tv_id)'
            );
            $deleteMovies->execute(['movie_id' => $this->movieId, 'tv_id' => $this->tvId]);
        }
        parent::tearDown();
    }

    public function testDetailsLiveInMediaDetailsCacheInsteadOfMovies(): void
    {
        assert($this->pdo !== null);
        $repository = new MovieRepository($this->pdo);
        $moviePayload = ['id' => $this->movieId, 'title' => 'Cache Movie', 'credits' => ['cast' => []]];
        $tvPayload = ['id' => $this->tvId, 'name' => 'Cache TV', 'credits' => ['cast' => []]];

        $repository->saveMovieDetails($moviePayload);
        $repository->saveTvDetails($tvPayload);

        self::assertSame($moviePayload, $repository->getMovieDetails($this->movieId));
        self::assertSame($tvPayload, $repository->getTvDetails($this->tvId));

        $summary = $this->pdo->prepare(
            'SELECT tmdb_payload::text AS payload, has_details FROM movies
             WHERE tmdb_id = :movie_id AND media_type = \'movie\''
        );
        $summary->execute(['movie_id' => $this->movieId]);
        $row = $summary->fetch();
        self::assertSame('{}', $row['payload'] ?? null);
        self::assertFalse((bool) ($row['has_details'] ?? true));

        $repository->saveMovieSummary(['id' => $this->movieId, 'title' => 'Updated Movie', 'genre_ids' => []]);

        $title = $this->pdo->prepare(
            'SELECT title FROM movies WHERE tmdb_id = :movie_id AND media_type = \'movie\''
        );
        $title->execute(['movie_id' => $this->movieId]);
        self::assertSame('Updated Movie', $title->fetchColumn());
        self::assertSame($moviePayload, $repository->getMovieDetails($this->movieId));
    }
}
