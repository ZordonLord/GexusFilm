<?php

declare(strict_types=1);

namespace App\Tests;

use App\Database;
use App\Repository\UserMediaRepository;
use PHPUnit\Framework\TestCase;
use Throwable;

final class UserMediaRepositoryTest extends TestCase
{
    private ?\PDO $pdo = null;
    private int $firstUserId = 0;
    private int $secondUserId = 0;

    protected function setUp(): void
    {
        parent::setUp();
        try {
            $this->pdo = Database::connect();
            $suffix = bin2hex(random_bytes(8));
            $insert = $this->pdo->prepare(
                'INSERT INTO users (email, password_hash) VALUES (:email, :hash) RETURNING id'
            );
            foreach (["media-a-$suffix@example.invalid", "media-b-$suffix@example.invalid"] as $index => $email) {
                $insert->execute(['email' => $email, 'hash' => password_hash('fixture-only', PASSWORD_ARGON2ID)]);
                $userId = (int) $insert->fetchColumn();
                if ($index === 0) {
                    $this->firstUserId = $userId;
                } else {
                    $this->secondUserId = $userId;
                }
            }
        } catch (Throwable $exception) {
            self::markTestSkipped('PostgreSQL integration database is not available.');
        }
    }

    protected function tearDown(): void
    {
        if ($this->pdo !== null && $this->firstUserId > 0 && $this->secondUserId > 0) {
            $statement = $this->pdo->prepare('DELETE FROM users WHERE id = :first OR id = :second');
            $statement->execute([
                'first' => $this->firstUserId,
                'second' => $this->secondUserId,
            ]);
        }
        parent::tearDown();
    }

    public function testFavoritesAreIdempotentAndIsolatedByOwnerAndMediaType(): void
    {
        $repository = new UserMediaRepository($this->pdo);
        $repository->add($this->firstUserId, 'favorites', 'movie', 550);
        $repository->add($this->firstUserId, 'favorites', 'movie', 550);
        $repository->add($this->firstUserId, 'favorites', 'tv', 550);

        self::assertTrue($repository->contains($this->firstUserId, 'favorites', 'movie', 550));
        self::assertTrue($repository->contains($this->firstUserId, 'favorites', 'tv', 550));
        self::assertFalse($repository->contains($this->secondUserId, 'favorites', 'movie', 550));
        self::assertCount(2, $repository->getList($this->firstUserId, 'favorites'));
        self::assertSame(2, $repository->countList($this->firstUserId, 'favorites'));
        self::assertSame(0, $repository->countList($this->secondUserId, 'favorites'));

        $repository->remove($this->firstUserId, 'favorites', 'movie', 550);
        self::assertFalse($repository->contains($this->firstUserId, 'favorites', 'movie', 550));
        self::assertTrue($repository->contains($this->firstUserId, 'favorites', 'tv', 550));
    }

    public function testListAndHistoryIncludeMediaSnapshots(): void
    {
        $repository = new UserMediaRepository($this->pdo);
        $sourceId = 1_000_000_000 + random_int(1, 999_999_999);

        $insertMovie = $this->pdo->prepare(
            'INSERT INTO movies (
                tmdb_id, media_type, title, original_title, overview, poster_path, backdrop_path,
                release_date, vote_average, popularity, genre_ids, genres, tmdb_payload
             ) VALUES (
                :tmdb_id, \'movie\', :title, :original_title, :overview, :poster_path, :backdrop_path,
                :release_date, :vote_average, :popularity, CAST(:genre_ids AS jsonb), CAST(:genres AS jsonb),
                CAST(:tmdb_payload AS jsonb)
             )'
        );
        $insertMovie->execute([
            'tmdb_id' => $sourceId,
            'title' => 'Тестовый фильм',
            'original_title' => 'Test Movie',
            'overview' => 'Описание',
            'poster_path' => '/poster.jpg',
            'backdrop_path' => '/backdrop.jpg',
            'release_date' => '2024-01-02',
            'vote_average' => 7.5,
            'popularity' => 12.345,
            'genre_ids' => json_encode([18]),
            'genres' => json_encode([['id' => 18, 'name' => 'Драма']]),
            'tmdb_payload' => json_encode(['id' => $sourceId]),
        ]);

        try {
            $repository->add($this->firstUserId, 'favorites', 'movie', $sourceId);
            $repository->recordVisit($this->firstUserId, 'movie', $sourceId);

            $favorites = $repository->getList($this->firstUserId, 'favorites');
            self::assertSame('Тестовый фильм', $favorites[0]['media']['title']);
            self::assertSame($sourceId, $favorites[0]['media']['id']);
            self::assertSame([18], $favorites[0]['media']['genre_ids']);
            self::assertSame([['id' => 18, 'name' => 'Драма']], $favorites[0]['media']['genres']);
            self::assertSame(7.5, $favorites[0]['media']['vote_average']);

            $history = $repository->getHistory($this->firstUserId);
            self::assertSame('Тестовый фильм', $history[0]['media']['title']);
            self::assertSame('/poster.jpg', $history[0]['media']['poster_path']);
        } finally {
            $deleteMovie = $this->pdo->prepare('DELETE FROM movies WHERE tmdb_id = :tmdb_id AND media_type = \'movie\'');
            $deleteMovie->execute(['tmdb_id' => $sourceId]);
        }
    }

    public function testHistoryDeduplicatesPerUserAndUpdatesLastVisit(): void
    {
        $repository = new UserMediaRepository($this->pdo);
        $repository->recordVisit($this->firstUserId, 'movie', 550);
        $firstViewedAt = $repository->getHistory($this->firstUserId)[0]['last_viewed_at'];
        sleep(1);
        $repository->recordVisit($this->firstUserId, 'movie', 550);

        $history = $repository->getHistory($this->firstUserId);
        self::assertCount(1, $history);
        self::assertGreaterThan(strtotime($firstViewedAt), strtotime($history[0]['last_viewed_at']));
        self::assertCount(0, $repository->getHistory($this->secondUserId));

        $repository->clearHistory($this->firstUserId);
        self::assertCount(0, $repository->getHistory($this->firstUserId));
    }

    public function testListStatusAndPublicStatsAreTrackedPerMedia(): void
    {
        $repository = new UserMediaRepository($this->pdo);
        // Уникальный идентификатор медиа, чтобы не смешиваться с данными разработки.
        $sourceId = 9_000_000_000 + random_int(1, 999_999_999);

        $repository->add($this->firstUserId, 'favorites', 'movie', $sourceId);
        $repository->add($this->secondUserId, 'favorites', 'movie', $sourceId);
        $repository->add($this->firstUserId, 'watch_later', 'movie', $sourceId, 'watching');
        $repository->add($this->secondUserId, 'watch_later', 'movie', $sourceId, 'planned');
        $repository->setListStatus($this->secondUserId, 'watch_later', 'movie', $sourceId, 'dropped');

        self::assertSame(
            ['list_status' => 'watching'],
            $repository->getEntry($this->firstUserId, 'watch_later', 'movie', $sourceId),
        );
        self::assertNull($repository->getEntry($this->secondUserId, 'watch_later', 'tv', $sourceId));
        self::assertNull($repository->getEntry($this->firstUserId, 'favorites', 'movie', $sourceId)['list_status']);

        $stats = $repository->getMediaListStats('movie', $sourceId);
        self::assertSame(2, $stats['favorites']);
        self::assertSame(1, $stats['watching']);
        self::assertSame(0, $stats['watched']);
        self::assertSame(0, $stats['planned']);
        self::assertSame(1, $stats['dropped']);

        $favorites = $repository->getList($this->firstUserId, 'favorites');
        self::assertNull($favorites[0]['list_status']);

        $bookmarks = $repository->getList($this->firstUserId, 'watch_later');
        self::assertSame('watching', $bookmarks[0]['list_status']);

        $repository->setListStatus($this->firstUserId, 'watch_later', 'movie', $sourceId, 'watched');
        self::assertSame(
            ['list_status' => 'watched'],
            $repository->getEntry($this->firstUserId, 'watch_later', 'movie', $sourceId),
        );
    }

    public function testRatingsAreUniquePerUserAndAggregated(): void
    {
        $repository = new UserMediaRepository($this->pdo);
        $sourceId = 9_000_000_000 + random_int(1, 999_999_999);

        self::assertNull($repository->getUserRating($this->firstUserId, 'movie', $sourceId));
        self::assertSame(['average' => null, 'count' => 0], $repository->getRatingSummary('movie', $sourceId));

        $repository->setRating($this->firstUserId, 'movie', $sourceId, 3);
        $repository->setRating($this->secondUserId, 'movie', $sourceId, 5);
        $repository->setRating($this->firstUserId, 'movie', $sourceId, 4);

        self::assertSame(4, $repository->getUserRating($this->firstUserId, 'movie', $sourceId));
        $summary = $repository->getRatingSummary('movie', $sourceId);
        self::assertSame(2, $summary['count']);
        self::assertSame(4.5, $summary['average']);

        $repository->deleteRating($this->firstUserId, 'movie', $sourceId);
        self::assertNull($repository->getUserRating($this->firstUserId, 'movie', $sourceId));
        self::assertSame(1, $repository->getRatingSummary('movie', $sourceId)['count']);
    }

    public function testEpisodeProgressIsIdempotentAndScopedByUser(): void
    {
        $repository = new UserMediaRepository($this->pdo);
        $sourceId = 9_000_000_000 + random_int(1, 999_999_999);

        $repository->markEpisodeWatched($this->firstUserId, 'tv', $sourceId, 1, 1);
        $repository->markEpisodeWatched($this->firstUserId, 'tv', $sourceId, 1, 1);
        $repository->markEpisodeWatched($this->firstUserId, 'tv', $sourceId, 2, 1);
        $repository->markEpisodeWatched($this->secondUserId, 'tv', $sourceId, 1, 1);

        $progress = $repository->getEpisodeProgress($this->firstUserId, 'tv', $sourceId);
        self::assertCount(2, $progress);
        self::assertSame(1, $progress[0]['season_number']);
        self::assertSame(1, $progress[0]['episode_number']);

        $repository->unmarkEpisodeWatched($this->firstUserId, 'tv', $sourceId, 1, 1);
        self::assertCount(1, $repository->getEpisodeProgress($this->firstUserId, 'tv', $sourceId));
        self::assertSame(1, $repository->resetProgress($this->firstUserId, 'tv', $sourceId));
        self::assertCount(0, $repository->getEpisodeProgress($this->firstUserId, 'tv', $sourceId));
        self::assertCount(1, $repository->getEpisodeProgress($this->secondUserId, 'tv', $sourceId));
    }
}
