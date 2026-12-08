<?php

declare(strict_types=1);

namespace App\Repository;

use PDO;

final class UserMediaRepository implements UserMediaRepositoryInterface
{
    public function __construct(private PDO $pdo)
    {
    }

    /** @return list<array{media_type: string, source_id: int, added_at: string, list_status: string|null}> */
    public function getList(int $userId, string $listType): array
    {
        $listId = $this->findListId($userId, $listType);
        if ($listId === null) {
            return [];
        }

        $statement = $this->pdo->prepare(
            'SELECT media_type, source_id, list_status, added_at
            FROM list_items
            WHERE list_id = :list_id AND source = :source
            ORDER BY added_at DESC, id DESC
            LIMIT 100'
        );
        $statement->execute(['list_id' => $listId, 'source' => 'tmdb']);

        return array_map(
            static fn (array $item): array => [
                'media_type' => (string) $item['media_type'],
                'source_id' => (int) $item['source_id'],
                'list_status' => $item['list_status'] === null ? null : (string) $item['list_status'],
                'added_at' => (string) $item['added_at'],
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
     * Текущий список статуса элемента избранного.
     *
     * @return array{list_status: string|null}|null null — элемент не в избранном
     */
    public function getFavoriteEntry(int $userId, string $mediaType, int $sourceId): ?array
    {
        $listId = $this->findListId($userId, 'favorites');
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

    /** Назначает или снимает список статуса у элемента избранного. */
    public function setListStatus(int $userId, string $mediaType, int $sourceId, ?string $listStatus): void
    {
        $listId = $this->findListId($userId, 'favorites');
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
     * и распределение по спискам статуса. Персональные данные не возвращаются.
     *
     * @return array{favorites: int, watching: int, watched: int, planned: int, dropped: int}
     */
    public function getMediaListStats(string $mediaType, int $sourceId): array
    {
        $cacheKey = sprintf('favorites-stats:v1:%s:%d', $mediaType, $sourceId);
        $cached = $this->getCachedStats($cacheKey);
        if ($cached !== null) {
            return $cached;
        }

        $statement = $this->pdo->prepare(
            "SELECT COUNT(*) AS favorites,
                COUNT(*) FILTER (WHERE li.list_status = 'watching') AS watching,
                COUNT(*) FILTER (WHERE li.list_status = 'watched') AS watched,
                COUNT(*) FILTER (WHERE li.list_status = 'planned') AS planned,
                COUNT(*) FILTER (WHERE li.list_status = 'dropped') AS dropped
            FROM list_items li
            JOIN user_lists ul ON ul.id = li.list_id
            WHERE ul.list_type = 'favorites' AND li.source = :source
                AND li.media_type = :media_type AND li.source_id = :source_id"
        );
        $statement->execute([
            'source' => 'tmdb',
            'media_type' => $mediaType,
            'source_id' => $sourceId,
        ]);
        $row = $statement->fetch();

        $stats = [
            'favorites' => (int) ($row['favorites'] ?? 0),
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

    /** @return list<array{media_type: string, source_id: int, last_viewed_at: string}> */
    public function getHistory(int $userId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT media_type, source_id, last_viewed_at
            FROM user_media_history
            WHERE user_id = :user_id AND source = :source
            ORDER BY last_viewed_at DESC, id DESC
            LIMIT 100'
        );
        $statement->execute(['user_id' => $userId, 'source' => 'tmdb']);

        return array_map(
            static fn (array $item): array => [
                'media_type' => (string) $item['media_type'],
                'source_id' => (int) $item['source_id'],
                'last_viewed_at' => (string) $item['last_viewed_at'],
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
