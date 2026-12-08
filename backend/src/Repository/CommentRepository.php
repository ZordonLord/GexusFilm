<?php

declare(strict_types=1);

namespace App\Repository;

use PDO;

final class CommentRepository implements CommentRepositoryInterface
{
    public function __construct(private PDO $pdo)
    {
    }

    public function create(
        int $userId,
        string $mediaType,
        int $sourceId,
        string $body,
        string $bodyHash,
        string $mediaTitle,
        ?int $mediaYear,
        ?string $posterPath,
    ): array {
        $statement = $this->pdo->prepare(
            "WITH inserted AS (
                INSERT INTO comments
                    (user_id, media_type, source_id, body, body_hash, media_title, media_year, poster_path)
                VALUES
                    (:user_id, :media_type, :source_id, :body, :body_hash, :media_title, :media_year, :poster_path)
                RETURNING id, user_id, body, created_at, edited_at
            )
            SELECT i.id, i.body, i.created_at, i.edited_at,
                   COALESCE(NULLIF(trim(u.display_name), ''), 'Пользователь') AS author_name
            FROM inserted i
            JOIN users u ON u.id = i.user_id"
        );
        $statement->execute([
            'user_id' => $userId,
            'media_type' => $mediaType,
            'source_id' => $sourceId,
            'body' => $body,
            'body_hash' => $bodyHash,
            'media_title' => $mediaTitle,
            'media_year' => $mediaYear,
            'poster_path' => $posterPath,
        ]);
        $comment = $statement->fetch();

        $this->invalidateLatestCache();

        return [
            'id' => (int) $comment['id'],
            'body' => (string) $comment['body'],
            'created_at' => (string) $comment['created_at'],
            'edited_at' => $comment['edited_at'] === null ? null : (string) $comment['edited_at'],
            'author_name' => (string) $comment['author_name'],
        ];
    }

    public function findById(int $id): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, user_id, body, created_at, edited_at
             FROM comments WHERE id = :id AND status = :status'
        );
        $statement->execute(['id' => $id, 'status' => 'published']);
        $comment = $statement->fetch();

        if ($comment === false) {
            return null;
        }

        return [
            'id' => (int) $comment['id'],
            'user_id' => (int) $comment['user_id'],
            'body' => (string) $comment['body'],
            'created_at' => (string) $comment['created_at'],
            'edited_at' => $comment['edited_at'] === null ? null : (string) $comment['edited_at'],
        ];
    }

    public function deleteOwned(int $id, int $userId): bool
    {
        $statement = $this->pdo->prepare(
            "UPDATE comments SET status = 'deleted', updated_at = NOW()
             WHERE id = :id AND user_id = :user_id AND status = 'published'"
        );
        $statement->execute(['id' => $id, 'user_id' => $userId]);
        $deleted = $statement->rowCount() > 0;

        if ($deleted) {
            $this->invalidateLatestCache();
        }

        return $deleted;
    }

    public function duplicateExists(
        int $userId,
        string $mediaType,
        int $sourceId,
        string $bodyHash,
        int $windowSeconds,
    ): bool {
        $statement = $this->pdo->prepare(
            "SELECT 1 FROM comments
             WHERE user_id = :user_id
               AND media_type = :media_type
               AND source_id = :source_id
               AND body_hash = :body_hash
               AND status = 'published'
               AND created_at > NOW() - (CAST(:window_seconds AS integer) * INTERVAL '1 second')
             LIMIT 1"
        );
        $statement->execute([
            'user_id' => $userId,
            'media_type' => $mediaType,
            'source_id' => $sourceId,
            'body_hash' => $bodyHash,
            'window_seconds' => $windowSeconds,
        ]);

        return $statement->fetchColumn() !== false;
    }

    public function listByMedia(
        string $mediaType,
        int $sourceId,
        int $limit,
        ?int $before,
        ?int $viewerId,
    ): array {
        $conditions = [
            'c.media_type = :media_type',
            'c.source_id = :source_id',
            "c.status = 'published'",
        ];
        $parameters = ['media_type' => $mediaType, 'source_id' => $sourceId];

        if ($before !== null) {
            $conditions[] = 'c.id < :before';
            $parameters['before'] = $before;
        }

        $statement = $this->pdo->prepare(
            'SELECT c.id, c.user_id, c.body, c.created_at, c.edited_at,
                    COALESCE(NULLIF(trim(u.display_name), \'\'), \'Пользователь\') AS author_name
             FROM comments c
             JOIN users u ON u.id = c.user_id
             WHERE ' . implode(' AND ', $conditions) . '
             ORDER BY c.id DESC
             LIMIT :limit'
        );
        $statement->bindValue(':limit', $limit + 1, PDO::PARAM_INT);
        foreach ($parameters as $name => $value) {
            $statement->bindValue(':' . $name, $value);
        }
        $statement->execute();

        $rows = $statement->fetchAll();
        $hasMore = count($rows) > $limit;
        if ($hasMore) {
            array_pop($rows);
        }

        $items = [];
        $nextBefore = null;
        foreach ($rows as $row) {
            $items[] = $this->formatListItem($row, $viewerId);
            $nextBefore = (int) $row['id'];
        }

        return [
            'items' => $items,
            'next_before' => $hasMore ? $nextBefore : null,
        ];
    }

    public function latest(int $limit): array
    {
        $cacheKey = 'comments-latest:v1:' . $limit;
        $cached = $this->getCachedLatest($cacheKey);
        if ($cached !== null) {
            return $cached;
        }

        $statement = $this->pdo->prepare(
            "SELECT c.id, c.body, c.created_at, c.media_type, c.source_id,
                    c.media_title, c.media_year, c.poster_path,
                    COALESCE(NULLIF(trim(u.display_name), ''), 'Пользователь') AS author_name
             FROM comments c
             JOIN users u ON u.id = c.user_id
             WHERE c.status = 'published'
             ORDER BY c.created_at DESC, c.id DESC
             LIMIT :limit"
        );
        $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
        $statement->execute();

        $items = array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'body' => (string) $row['body'],
            'created_at' => (string) $row['created_at'],
            'media_type' => (string) $row['media_type'],
            'source_id' => (int) $row['source_id'],
            'media_title' => (string) $row['media_title'],
            'media_year' => $row['media_year'] === null ? null : (int) $row['media_year'],
            'poster_path' => $row['poster_path'] === null ? null : (string) $row['poster_path'],
            'author_name' => (string) $row['author_name'],
        ], $statement->fetchAll());

        $this->saveCachedLatest($cacheKey, $items);

        return $items;
    }

    public function countByMedia(string $mediaType, int $sourceId): int
    {
        $statement = $this->pdo->prepare(
            "SELECT COUNT(*) FROM comments
             WHERE media_type = :media_type AND source_id = :source_id AND status = 'published'"
        );
        $statement->execute(['media_type' => $mediaType, 'source_id' => $sourceId]);

        return (int) $statement->fetchColumn();
    }

    /** @param array<string, mixed> $row */
    private function formatListItem(array $row, ?int $viewerId): array
    {
        return [
            'id' => (int) $row['id'],
            'body' => (string) $row['body'],
            'created_at' => (string) $row['created_at'],
            'edited_at' => $row['edited_at'] === null ? null : (string) $row['edited_at'],
            'author_name' => (string) $row['author_name'],
            'is_own' => $viewerId !== null && (int) $row['user_id'] === $viewerId,
        ];
    }

    /** @return list<array<string, mixed>>|null */
    private function getCachedLatest(string $cacheKey): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT response FROM api_cache WHERE cache_key = :cache_key AND expires_at > NOW()'
        );
        $statement->execute(['cache_key' => $cacheKey]);
        $response = $statement->fetchColumn();

        if (!is_string($response)) {
            return null;
        }

        $items = json_decode($response, true);

        return is_array($items) ? $items : null;
    }

    /** @param list<array<string, mixed>> $items */
    private function saveCachedLatest(string $cacheKey, array $items): void
    {
        $statement = $this->pdo->prepare(
            "INSERT INTO api_cache (cache_key, response, expires_at)
             VALUES (:cache_key, CAST(:response AS jsonb), NOW() + INTERVAL '1 minute')
             ON CONFLICT (cache_key)
             DO UPDATE SET response = EXCLUDED.response, expires_at = EXCLUDED.expires_at, updated_at = NOW()"
        );
        $statement->execute([
            'cache_key' => $cacheKey,
            'response' => json_encode($items, JSON_UNESCAPED_UNICODE),
        ]);
    }

    private function invalidateLatestCache(): void
    {
        $this->pdo->prepare("DELETE FROM api_cache WHERE cache_key LIKE 'comments-latest:v1:%'")->execute();
    }
}
