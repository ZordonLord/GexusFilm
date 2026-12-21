<?php

declare(strict_types=1);

namespace App\Repository;

use PDO;

final class UserMediaRepository implements UserMediaRepositoryInterface
{
    public function __construct(private PDO $pdo)
    {
    }

    /** @return list<array{media_type: string, source_id: int, added_at: string, list_status: string|null, media: array<string, mixed>|null}> */
    public function getList(int $userId, string $listType): array
    {
        $listId = $this->findListId($userId, $listType);
        if ($listId === null) {
            return [];
        }

        $statement = $this->pdo->prepare(
            'SELECT li.media_type, li.source_id, li.list_status, li.added_at,
                m.tmdb_id AS media_id, m.title, m.original_title, m.overview, m.poster_path,
                m.backdrop_path, m.release_date, m.vote_average, m.popularity, m.genre_ids, m.genres
            FROM list_items li
            LEFT JOIN movies m ON m.tmdb_id = li.source_id AND m.media_type = li.media_type
            WHERE li.list_id = :list_id AND li.source = :source
            ORDER BY li.added_at DESC, li.id DESC
            LIMIT 100'
        );
        $statement->execute(['list_id' => $listId, 'source' => 'tmdb']);

        return array_map(
            fn (array $item): array => [
                'media_type' => (string) $item['media_type'],
                'source_id' => (int) $item['source_id'],
                'list_status' => $item['list_status'] === null ? null : (string) $item['list_status'],
                'added_at' => (string) $item['added_at'],
                'media' => $this->buildMediaSnapshot($item),
            ],
            $statement->fetchAll(),
        );
    }

    public function contains(int $userId, string $listType, string $mediaType, int $sourceId): bool
    {
        $listId = $this->findListId($userId, $listType);
        if ($listId === null) {
            return false;
        }

        $statement = $this->pdo->prepare(
            'SELECT 1 FROM list_items
            WHERE list_id = :list_id AND source = :source
                AND media_type = :media_type AND source_id = :source_id'
        );
        $statement->execute([
            'list_id' => $listId,
            'source' => 'tmdb',
            'media_type' => $mediaType,
            'source_id' => $sourceId,
        ]);

        return $statement->fetchColumn() !== false;
    }

    /** Количество элементов в списке пользователя. */
    public function countList(int $userId, string $listType): int
    {
        $listId = $this->findListId($userId, $listType);
        if ($listId === null) {
            return 0;
        }

        $statement = $this->pdo->prepare(
            'SELECT COUNT(*) FROM list_items WHERE list_id = :list_id AND source = :source'
        );
        $statement->execute(['list_id' => $listId, 'source' => 'tmdb']);

        return (int) $statement->fetchColumn();
    }

    /**
     * Элемент списка с его статусом-закладкой.
     *
     * @return array{list_status: string|null}|null null — элемента нет в списке
     */
    public function getEntry(int $userId, string $listType, string $mediaType, int $sourceId): ?array
    {
        $listId = $this->findListId($userId, $listType);
        if ($listId === null) {
            return null;
        }

        $statement = $this->pdo->prepare(
            'SELECT list_status FROM list_items
            WHERE list_id = :list_id AND source = :source
                AND media_type = :media_type AND source_id = :source_id'
        );
        $statement->execute([
            'list_id' => $listId,
            'source' => 'tmdb',
            'media_type' => $mediaType,
            'source_id' => $sourceId,
        ]);
        $listStatus = $statement->fetchColumn();

        return $listStatus === false ? null : ['list_status' => $listStatus === null ? null : (string) $listStatus];
    }

    public function add(int $userId, string $listType, string $mediaType, int $sourceId, ?string $listStatus = null): void
    {
        $this->pdo->beginTransaction();
        try {
            $statement = $this->pdo->prepare(
                'INSERT INTO user_lists (user_id, list_type)
                VALUES (:user_id, :list_type)
                ON CONFLICT (user_id, list_type) DO NOTHING'
            );
            $statement->execute(['user_id' => $userId, 'list_type' => $listType]);
            $listId = $this->findListId($userId, $listType);

            $item = $this->pdo->prepare(
                'INSERT INTO list_items (list_id, media_type, source, source_id, list_status)
                VALUES (:list_id, :media_type, :source, :source_id, :list_status)
                ON CONFLICT (list_id, media_type, source, source_id)
                DO NOTHING'
            );
            $item->execute([
                'list_id' => $listId,
                'media_type' => $mediaType,
                'source' => 'tmdb',
                'source_id' => $sourceId,
                'list_status' => $listStatus,
            ]);
            $this->pdo->commit();
        } catch (\Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $exception;
        }
    }

    public function remove(int $userId, string $listType, string $mediaType, int $sourceId): void
    {
        $listId = $this->findListId($userId, $listType);
        if ($listId === null) {
            return;
        }

        $statement = $this->pdo->prepare(
            'DELETE FROM list_items
            WHERE list_id = :list_id AND source = :source
                AND media_type = :media_type AND source_id = :source_id'
        );
        $statement->execute([
            'list_id' => $listId,
            'source' => 'tmdb',
            'media_type' => $mediaType,
            'source_id' => $sourceId,
        ]);
    }

    /** Назначает список-закладку элементу списка watch_later. */
    public function setListStatus(
        int $userId,
        string $listType,
        string $mediaType,
        int $sourceId,
        ?string $listStatus,
    ): void {
        $listId = $this->findListId($userId, $listType);
        if ($listId === null) {
            return;
        }

        $statement = $this->pdo->prepare(
            'UPDATE list_items SET list_status = :list_status
            WHERE list_id = :list_id AND source = :source
                AND media_type = :media_type AND source_id = :source_id'
        );
        $statement->execute([
            'list_id' => $listId,
            'source' => 'tmdb',
            'media_type' => $mediaType,
            'source_id' => $sourceId,
            'list_status' => $listStatus,
        ]);
    }

    /**
     * Публичная агрегированная статистика по медиа: сколько людей в избранном
     * и распределение по спискам-закладкам. Персональные данные не возвращаются.
     *
     * @return array{favorites: int, watching: int, watched: int, planned: int, dropped: int}
     */
    public function getMediaListStats(string $mediaType, int $sourceId): array
    {
        $cacheKey = sprintf('favorites-stats:v2:%s:%d', $mediaType, $sourceId);
        $cached = $this->getCachedStats($cacheKey);
        if ($cached !== null) {
            return $cached;
        }

        $favoriteStatement = $this->pdo->prepare(
            "SELECT COUNT(*)
            FROM list_items li
            JOIN user_lists ul ON ul.id = li.list_id
            WHERE ul.list_type = 'favorites' AND li.source = :source
                AND li.media_type = :media_type AND li.source_id = :source_id"
        );
        $favoriteStatement->execute([
            'source' => 'tmdb',
            'media_type' => $mediaType,
            'source_id' => $sourceId,
        ]);

        $statusStatement = $this->pdo->prepare(
            "SELECT
                COUNT(*) FILTER (WHERE li.list_status = 'watching') AS watching,
                COUNT(*) FILTER (WHERE li.list_status = 'watched') AS watched,
                COUNT(*) FILTER (WHERE li.list_status = 'planned') AS planned,
                COUNT(*) FILTER (WHERE li.list_status = 'dropped') AS dropped
            FROM list_items li
            JOIN user_lists ul ON ul.id = li.list_id
            WHERE ul.list_type = 'watch_later' AND li.source = :source
                AND li.media_type = :media_type AND li.source_id = :source_id"
        );
        $statusStatement->execute([
            'source' => 'tmdb',
            'media_type' => $mediaType,
            'source_id' => $sourceId,
        ]);
        $row = $statusStatement->fetch();

        $stats = [
            'favorites' => (int) $favoriteStatement->fetchColumn(),
            'watching' => (int) ($row['watching'] ?? 0),
            'watched' => (int) ($row['watched'] ?? 0),
            'planned' => (int) ($row['planned'] ?? 0),
            'dropped' => (int) ($row['dropped'] ?? 0),
        ];

        $this->saveCachedStats($cacheKey, $stats, 60);

        return $stats;
    }

    /** @return array{favorites: int, watching: int, watched: int, planned: int, dropped: int}|null */
    private function getCachedStats(string $cacheKey): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT response FROM api_cache WHERE cache_key = :cache_key AND expires_at > NOW()'
        );
        $statement->execute(['cache_key' => $cacheKey]);
        $response = $statement->fetchColumn();

        if (!is_string($response)) {
            return null;
        }

        $stats = json_decode($response, true);

        return is_array($stats) ? $stats : null;
    }

    /** @param array{favorites: int, watching: int, watched: int, planned: int, dropped: int} $stats */
    private function saveCachedStats(string $cacheKey, array $stats, int $ttlSeconds): void
    {
        $statement = $this->pdo->prepare(
            "INSERT INTO api_cache (cache_key, response, expires_at)
            VALUES (:cache_key, CAST(:response AS jsonb), NOW() + (CAST(:ttl_seconds AS integer) * INTERVAL '1 second'))
            ON CONFLICT (cache_key)
            DO UPDATE SET
                response = EXCLUDED.response,
                expires_at = EXCLUDED.expires_at,
                updated_at = NOW()"
        );
        $statement->execute([
            'cache_key' => $cacheKey,
            'response' => json_encode($stats, JSON_UNESCAPED_UNICODE),
            'ttl_seconds' => $ttlSeconds,
        ]);
    }

    /** @return list<array{media_type: string, source_id: int, last_viewed_at: string, media: array<string, mixed>|null}> */
    public function getHistory(int $userId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT h.media_type, h.source_id, h.last_viewed_at,
                m.tmdb_id AS media_id, m.title, m.original_title, m.overview, m.poster_path,
                m.backdrop_path, m.release_date, m.vote_average, m.popularity, m.genre_ids, m.genres
            FROM user_media_history h
            LEFT JOIN movies m ON m.tmdb_id = h.source_id AND m.media_type = h.media_type
            WHERE h.user_id = :user_id AND h.source = :source
            ORDER BY h.last_viewed_at DESC, h.id DESC
            LIMIT 100'
        );
        $statement->execute(['user_id' => $userId, 'source' => 'tmdb']);

        return array_map(
            fn (array $item): array => [
                'media_type' => (string) $item['media_type'],
                'source_id' => (int) $item['source_id'],
                'last_viewed_at' => (string) $item['last_viewed_at'],
                'media' => $this->buildMediaSnapshot($item),
            ],
            $statement->fetchAll(),
        );
    }

    public function recordVisit(int $userId, string $mediaType, int $sourceId): void
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO user_media_history (user_id, media_type, source, source_id)
            VALUES (:user_id, :media_type, :source, :source_id)
            ON CONFLICT (user_id, media_type, source, source_id)
            DO UPDATE SET last_viewed_at = NOW()'
        );
        $statement->execute([
            'user_id' => $userId,
            'media_type' => $mediaType,
            'source' => 'tmdb',
            'source_id' => $sourceId,
        ]);
    }

    public function clearHistory(int $userId): void
    {
        $statement = $this->pdo->prepare('DELETE FROM user_media_history WHERE user_id = :user_id');
        $statement->execute(['user_id' => $userId]);
    }

    /** @return array{average: float|null, count: int} */
    public function getRatingSummary(string $mediaType, int $sourceId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT AVG(rating) AS average, COUNT(*) AS count
            FROM user_ratings
            WHERE media_type = :media_type AND source = :source AND source_id = :source_id'
        );
        $statement->execute([
            'media_type' => $mediaType,
            'source' => 'tmdb',
            'source_id' => $sourceId,
        ]);
        $row = $statement->fetch();

        return [
            'average' => $row['average'] === null ? null : (float) $row['average'],
            'count' => (int) ($row['count'] ?? 0),
        ];
    }

    public function getUserRating(int $userId, string $mediaType, int $sourceId): ?int
    {
        $statement = $this->pdo->prepare(
            'SELECT rating FROM user_ratings
            WHERE user_id = :user_id AND media_type = :media_type
                AND source = :source AND source_id = :source_id'
        );
        $statement->execute([
            'user_id' => $userId,
            'media_type' => $mediaType,
            'source' => 'tmdb',
            'source_id' => $sourceId,
        ]);
        $rating = $statement->fetchColumn();

        return $rating === false ? null : (int) $rating;
    }

    /** Одна оценка на пользователя и медиа: повторная запись обновляет значение. */
    public function setRating(int $userId, string $mediaType, int $sourceId, int $rating): void
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO user_ratings (user_id, media_type, source, source_id, rating)
            VALUES (:user_id, :media_type, :source, :source_id, :rating)
            ON CONFLICT (user_id, media_type, source, source_id)
            DO UPDATE SET rating = EXCLUDED.rating, updated_at = NOW()'
        );
        $statement->execute([
            'user_id' => $userId,
            'media_type' => $mediaType,
            'source' => 'tmdb',
            'source_id' => $sourceId,
            'rating' => $rating,
        ]);
    }

    public function deleteRating(int $userId, string $mediaType, int $sourceId): void
    {
        $statement = $this->pdo->prepare(
            'DELETE FROM user_ratings
            WHERE user_id = :user_id AND media_type = :media_type
                AND source = :source AND source_id = :source_id'
        );
        $statement->execute([
            'user_id' => $userId,
            'media_type' => $mediaType,
            'source' => 'tmdb',
            'source_id' => $sourceId,
        ]);
    }

    /** @return list<array{season_number: int, episode_number: int, watched_at: string}> */
    public function getEpisodeProgress(int $userId, string $mediaType, int $sourceId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT season_number, episode_number, watched_at
            FROM episode_progress
            WHERE user_id = :user_id AND media_type = :media_type
                AND source = :source AND source_id = :source_id
            ORDER BY season_number ASC, episode_number ASC'
        );
        $statement->execute([
            'user_id' => $userId,
            'media_type' => $mediaType,
            'source' => 'tmdb',
            'source_id' => $sourceId,
        ]);

        return array_map(
            static fn (array $item): array => [
                'season_number' => (int) $item['season_number'],
                'episode_number' => (int) $item['episode_number'],
                'watched_at' => (string) $item['watched_at'],
            ],
            $statement->fetchAll(),
        );
    }

    public function markEpisodeWatched(
        int $userId,
        string $mediaType,
        int $sourceId,
        int $seasonNumber,
        int $episodeNumber,
    ): void {
        $statement = $this->pdo->prepare(
            'INSERT INTO episode_progress
                (user_id, media_type, source, source_id, season_number, episode_number)
            VALUES (:user_id, :media_type, :source, :source_id, :season_number, :episode_number)
            ON CONFLICT (user_id, media_type, source, source_id, season_number, episode_number)
            DO NOTHING'
        );
        $statement->execute([
            'user_id' => $userId,
            'media_type' => $mediaType,
            'source' => 'tmdb',
            'source_id' => $sourceId,
            'season_number' => $seasonNumber,
            'episode_number' => $episodeNumber,
        ]);
    }

    public function unmarkEpisodeWatched(
        int $userId,
        string $mediaType,
        int $sourceId,
        int $seasonNumber,
        int $episodeNumber,
    ): void {
        $statement = $this->pdo->prepare(
            'DELETE FROM episode_progress
            WHERE user_id = :user_id AND media_type = :media_type
                AND source = :source AND source_id = :source_id
                AND season_number = :season_number AND episode_number = :episode_number'
        );
        $statement->execute([
            'user_id' => $userId,
            'media_type' => $mediaType,
            'source' => 'tmdb',
            'source_id' => $sourceId,
            'season_number' => $seasonNumber,
            'episode_number' => $episodeNumber,
        ]);
    }

    public function resetProgress(int $userId, string $mediaType, int $sourceId): int
    {
        $statement = $this->pdo->prepare(
            'DELETE FROM episode_progress
            WHERE user_id = :user_id AND media_type = :media_type
                AND source = :source AND source_id = :source_id'
        );
        $statement->execute([
            'user_id' => $userId,
            'media_type' => $mediaType,
            'source' => 'tmdb',
            'source_id' => $sourceId,
        ]);

        return $statement->rowCount();
    }

    /**
     * Снапшот медиа из таблицы movies для карточек личной библиотеки.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>|null
     */
    private function buildMediaSnapshot(array $row): ?array
    {
        if (($row['media_id'] ?? null) === null) {
            return null;
        }

        return [
            'id' => (int) $row['media_id'],
            'media_type' => (string) $row['media_type'],
            'title' => $row['title'] === null ? null : (string) $row['title'],
            'original_title' => $row['original_title'] === null ? null : (string) $row['original_title'],
            'overview' => $row['overview'] === null ? null : (string) $row['overview'],
            'poster_path' => $row['poster_path'] === null ? null : (string) $row['poster_path'],
            'backdrop_path' => $row['backdrop_path'] === null ? null : (string) $row['backdrop_path'],
            'release_date' => $row['release_date'] === null ? null : (string) $row['release_date'],
            'vote_average' => $row['vote_average'] === null ? null : (float) $row['vote_average'],
            'popularity' => $row['popularity'] === null ? null : (float) $row['popularity'],
            'genre_ids' => $this->decodeJsonArray($row['genre_ids'] ?? null),
            'genres' => $this->decodeJsonArray($row['genres'] ?? null),
        ];
    }

    /** @return list<mixed> */
    private function decodeJsonArray(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }
        if (!is_string($value) || $value === '') {
            return [];
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : [];
    }

    private function findListId(int $userId, string $listType): ?int
    {
        $statement = $this->pdo->prepare(
            'SELECT id FROM user_lists WHERE user_id = :user_id AND list_type = :list_type'
        );
        $statement->execute(['user_id' => $userId, 'list_type' => $listType]);
        $id = $statement->fetchColumn();

        return $id === false ? null : (int) $id;
    }
}
