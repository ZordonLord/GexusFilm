<?php

declare(strict_types=1);

namespace App\Repository;

use InvalidArgumentException;
use PDO;

final class AdminRepository implements AdminRepositoryInterface
{
    private const CACHE_PURGE_SCOPES = [
        'comments-latest' => "cache_key LIKE 'comments-latest:v1:%'",
        'favorites-stats' => "cache_key LIKE 'favorites-stats:v1:%'",
        'search' => "cache_key LIKE 'cache:search:%' OR cache_key LIKE 'cache:search-%'",
        'discover' => "cache_key LIKE 'cache:discover:%' OR cache_key LIKE 'cache:discover-%'",
        'catalog' => "cache_key LIKE 'cache:catalog:%'",
        'details' => "cache_key LIKE 'cache:details:%'",
    ];

    public function __construct(private PDO $pdo)
    {
    }

    public function findRole(int $userId): ?string
    {
        $statement = $this->pdo->prepare('SELECT role FROM user_roles WHERE user_id = :user_id');
        $statement->execute(['user_id' => $userId]);
        $role = $statement->fetchColumn();

        return $role === false ? null : (string) $role;
    }

    public function setRole(int $userId, ?string $role, ?int $grantedBy): void
    {
        if ($role === null) {
            $this->pdo->prepare('DELETE FROM user_roles WHERE user_id = :user_id')
                ->execute(['user_id' => $userId]);

            return;
        }

        $statement = $this->pdo->prepare(
            'INSERT INTO user_roles (user_id, role, granted_by, granted_at, updated_at)
             VALUES (:user_id, :role, :granted_by, NOW(), NOW())
             ON CONFLICT (user_id) DO UPDATE SET
                 role = EXCLUDED.role,
                 granted_by = EXCLUDED.granted_by,
                 updated_at = NOW()'
        );
        $statement->execute([
            'user_id' => $userId,
            'role' => $role,
            'granted_by' => $grantedBy,
        ]);
    }

    public function countRole(string $role): int
    {
        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM user_roles WHERE role = :role');
        $statement->execute(['role' => $role]);

        return (int) $statement->fetchColumn();
    }

    public function adminFindUser(int $userId): ?array
    {
        $statement = $this->pdo->prepare($this->userSelectSql() . ' WHERE u.id = :id');
        $statement->execute(['id' => $userId]);
        $row = $statement->fetch();

        return $row === false ? null : $this->normalizeUserRow($row);
    }

    public function adminListUsers(string $query, ?string $role, int $limit, int $offset): array
    {
        [$conditions, $params] = $this->userConditions($query, $role);
        $sql = $this->userSelectSql()
            . ($conditions !== [] ? ' WHERE ' . implode(' AND ', $conditions) : '')
            . ' ORDER BY u.created_at DESC, u.id DESC LIMIT :limit OFFSET :offset';
        $statement = $this->pdo->prepare($sql);
        foreach ($params as $name => $value) {
            $statement->bindValue(':' . $name, $value);
        }
        $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
        $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
        $statement->execute();

        return array_map(fn (array $row): array => $this->normalizeUserRow($row), $statement->fetchAll());
    }

    public function adminCountUsers(string $query, ?string $role): int
    {
        [$conditions, $params] = $this->userConditions($query, $role);
        $sql = 'SELECT COUNT(*) FROM users u LEFT JOIN user_roles ur ON ur.user_id = u.id'
            . ($conditions !== [] ? ' WHERE ' . implode(' AND ', $conditions) : '');
        $statement = $this->pdo->prepare($sql);
        $statement->execute($params);

        return (int) $statement->fetchColumn();
    }

    public function incrementSessionVersion(int $userId): int
    {
        $statement = $this->pdo->prepare(
            'UPDATE users SET session_version = session_version + 1, updated_at = NOW()
             WHERE id = :id RETURNING session_version'
        );
        $statement->execute(['id' => $userId]);
        $version = $statement->fetchColumn();

        return $version === false ? 0 : (int) $version;
    }

    public function adminListComments(
        string $status,
        string $query,
        ?string $mediaType,
        ?int $sourceId,
        int $limit,
        int $offset,
    ): array {
        [$conditions, $params] = $this->commentConditions($status, $query, $mediaType, $sourceId);
        $sql = $this->commentSelectSql()
            . ($conditions !== [] ? ' WHERE ' . implode(' AND ', $conditions) : '')
            . ' ORDER BY c.created_at DESC, c.id DESC LIMIT :limit OFFSET :offset';
        $statement = $this->pdo->prepare($sql);
        foreach ($params as $name => $value) {
            $statement->bindValue(':' . $name, $value);
        }
        $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
        $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
        $statement->execute();

        return array_map(fn (array $row): array => $this->normalizeCommentRow($row), $statement->fetchAll());
    }

    public function adminCountComments(
        string $status,
        string $query,
        ?string $mediaType,
        ?int $sourceId,
    ): int {
        [$conditions, $params] = $this->commentConditions($status, $query, $mediaType, $sourceId);
        $sql = 'SELECT COUNT(*) FROM comments c JOIN users u ON u.id = c.user_id'
            . ($conditions !== [] ? ' WHERE ' . implode(' AND ', $conditions) : '');
        $statement = $this->pdo->prepare($sql);
        $statement->execute($params);

        return (int) $statement->fetchColumn();
    }

    public function adminFindComment(int $commentId): ?array
    {
        $statement = $this->pdo->prepare($this->commentSelectSql() . ' WHERE c.id = :id');
        $statement->execute(['id' => $commentId]);
        $row = $statement->fetch();

        return $row === false ? null : $this->normalizeCommentRow($row);
    }

    public function adminSetCommentStatus(int $commentId, string $status): ?array
    {
        $exists = $this->pdo->prepare('SELECT 1 FROM comments WHERE id = :id');
        $exists->execute(['id' => $commentId]);
        if ($exists->fetchColumn() === false) {
            return null;
        }

        $statement = $this->pdo->prepare(
            'UPDATE comments SET status = :status, updated_at = NOW() WHERE id = :id'
        );
        $statement->execute(['status' => $status, 'id' => $commentId]);

        $this->pdo->prepare("DELETE FROM api_cache WHERE cache_key LIKE 'comments-latest:v1:%'")->execute();

        return $this->adminFindComment($commentId);
    }

    public function commentStatusCounts(): array
    {
        $statement = $this->pdo->prepare('SELECT status, COUNT(*) AS total FROM comments GROUP BY status');
        $statement->execute();
        $counts = ['published' => 0, 'pending' => 0, 'hidden' => 0, 'deleted' => 0];

        foreach ($statement->fetchAll() as $row) {
            $status = (string) $row['status'];
            $counts[$status] = (int) $row['total'];
        }

        return $counts;
    }

    public function cacheStats(): array
    {
        $statement = $this->pdo->prepare(
            "SELECT COUNT(*) AS total_rows,
                    COUNT(*) FILTER (WHERE expires_at <= NOW()) AS expired_rows,
                    COUNT(*) FILTER (WHERE expires_at > NOW()) AS active_rows,
                    COALESCE(SUM(pg_column_size(response)), 0) AS payload_bytes,
                    MIN(expires_at) AS next_expiry,
                    MAX(updated_at) AS last_updated
             FROM api_cache"
        );
        $statement->execute();
        $summary = $statement->fetch() ?: [];

        $namespacesStatement = $this->pdo->prepare(
            "SELECT split_part(cache_key, ':', 1) || ':' || split_part(cache_key, ':', 2) AS namespace,
                    COUNT(*) AS rows,
                    COALESCE(SUM(pg_column_size(response)), 0) AS payload_bytes
             FROM api_cache
             GROUP BY 1
             ORDER BY rows DESC, namespace ASC
             LIMIT 20"
        );
        $namespacesStatement->execute();
        $namespaces = array_map(static fn (array $row): array => [
            'namespace' => (string) $row['namespace'],
            'rows' => (int) $row['rows'],
            'payload_bytes' => (int) $row['payload_bytes'],
        ], $namespacesStatement->fetchAll());

        return [
            'total_rows' => (int) ($summary['total_rows'] ?? 0),
            'active_rows' => (int) ($summary['active_rows'] ?? 0),
            'expired_rows' => (int) ($summary['expired_rows'] ?? 0),
            'payload_bytes' => (int) ($summary['payload_bytes'] ?? 0),
            'next_expiry' => $summary['next_expiry'] ?? null,
            'last_updated' => $summary['last_updated'] ?? null,
            'namespaces' => $namespaces,
        ];
    }

    public function purgeCache(string $scope): int
    {
        if ($scope === 'expired') {
            $statement = $this->pdo->prepare('DELETE FROM api_cache WHERE expires_at <= NOW()');

            return $statement->execute() ? $statement->rowCount() : 0;
        }

        $condition = self::CACHE_PURGE_SCOPES[$scope] ?? null;
        if ($condition === null) {
            throw new InvalidArgumentException('Неизвестная область очистки кэша');
        }

        $statement = $this->pdo->prepare('DELETE FROM api_cache WHERE ' . $condition);

        return $statement->execute() ? $statement->rowCount() : 0;
    }

    public function purgeExpiredCacheBatches(int $batchSize = 10000): int
    {
        $limit = max(1, min($batchSize, 100000));
        // Пакетная очистка не держит долгую блокировку на api_cache при большом объёме.
        $statement = $this->pdo->prepare(
            'DELETE FROM api_cache
             WHERE cache_key IN (
                 SELECT cache_key
                 FROM api_cache
                 WHERE expires_at <= NOW()
                 ORDER BY expires_at
                 LIMIT :limit
                 FOR UPDATE SKIP LOCKED
             )'
        );
        $deleted = 0;

        do {
            $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
            $statement->execute();
            $affected = $statement->rowCount();
            $deleted += $affected;
        } while ($affected === $limit);

        return $deleted;
    }

    public function recordAudit(array $entry): void
    {
        $metadata = json_encode(
            $entry['metadata'] ?? [],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        );
        $statement = $this->pdo->prepare(
            'INSERT INTO admin_audit_log
                (actor_user_id, action, entity_type, entity_id, reason, metadata, ip_hash)
             VALUES
                (:actor_user_id, :action, :entity_type, :entity_id, :reason, CAST(:metadata AS jsonb), :ip_hash)'
        );
        $statement->execute([
            'actor_user_id' => $entry['actor_user_id'] ?? null,
            'action' => (string) $entry['action'],
            'entity_type' => $entry['entity_type'] ?? null,
            'entity_id' => $entry['entity_id'] ?? null,
            'reason' => $entry['reason'] ?? null,
            'metadata' => $metadata,
            'ip_hash' => $entry['ip_hash'] ?? null,
        ]);
    }

    public function listAudit(?string $action, ?int $actorId, int $limit, int $offset): array
    {
        [$conditions, $params] = $this->auditConditions($action, $actorId);
        $sql = 'SELECT a.id, a.actor_user_id, a.action, a.entity_type, a.entity_id, a.reason,
                       a.metadata, a.created_at, u.email AS actor_email, u.display_name AS actor_name
                FROM admin_audit_log a
                LEFT JOIN users u ON u.id = a.actor_user_id'
            . ($conditions !== [] ? ' WHERE ' . implode(' AND ', $conditions) : '')
            . ' ORDER BY a.id DESC LIMIT :limit OFFSET :offset';
        $statement = $this->pdo->prepare($sql);
        foreach ($params as $name => $value) {
            $statement->bindValue(':' . $name, $value);
        }
        $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
        $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
        $statement->execute();

        return array_map(static function (array $row): array {
            $metadata = json_decode((string) ($row['metadata'] ?? '{}'), true);

            return [
                'id' => (int) $row['id'],
                'actor_user_id' => $row['actor_user_id'] === null ? null : (int) $row['actor_user_id'],
                'actor_email' => $row['actor_email'] === null ? null : (string) $row['actor_email'],
                'actor_name' => $row['actor_name'] === null ? null : (string) $row['actor_name'],
                'action' => (string) $row['action'],
                'entity_type' => $row['entity_type'] === null ? null : (string) $row['entity_type'],
                'entity_id' => $row['entity_id'] === null ? null : (int) $row['entity_id'],
                'reason' => $row['reason'] === null ? null : (string) $row['reason'],
                'metadata' => is_array($metadata) ? $metadata : [],
                'created_at' => (string) $row['created_at'],
            ];
        }, $statement->fetchAll());
    }

    public function countAudit(?string $action, ?int $actorId): int
    {
        [$conditions, $params] = $this->auditConditions($action, $actorId);
        $sql = 'SELECT COUNT(*) FROM admin_audit_log a'
            . ($conditions !== [] ? ' WHERE ' . implode(' AND ', $conditions) : '');
        $statement = $this->pdo->prepare($sql);
        $statement->execute($params);

        return (int) $statement->fetchColumn();
    }

    public function overviewStats(): array
    {
        $usersStatement = $this->pdo->prepare(
            "SELECT COUNT(*) AS users_total,
                    COUNT(*) FILTER (WHERE u.email_verified_at IS NOT NULL) AS users_verified,
                    COUNT(*) FILTER (WHERE u.created_at >= NOW() - INTERVAL '7 days') AS users_new_7d,
                    COUNT(*) FILTER (WHERE ur.role = 'admin') AS admins,
                    COUNT(*) FILTER (WHERE ur.role = 'moderator') AS moderators
             FROM users u
             LEFT JOIN user_roles ur ON ur.user_id = u.id"
        );
        $usersStatement->execute();
        $users = $usersStatement->fetch() ?: [];
        $comments = $this->commentStatusCounts();

        return [
            'users_total' => (int) ($users['users_total'] ?? 0),
            'users_verified' => (int) ($users['users_verified'] ?? 0),
            'users_new_7d' => (int) ($users['users_new_7d'] ?? 0),
            'admins' => (int) ($users['admins'] ?? 0),
            'moderators' => (int) ($users['moderators'] ?? 0),
            'comments_published' => $comments['published'],
            'comments_pending' => $comments['pending'],
            'comments_hidden' => $comments['hidden'],
            'comments_deleted' => $comments['deleted'],
            'comments_total' => array_sum($comments),
        ];
    }

    private function userSelectSql(): string
    {
        return "SELECT u.id, u.email, u.display_name, u.email_verified_at, u.created_at,
                       u.session_version, COALESCE(ur.role, 'user') AS role,
                       (SELECT COUNT(*) FROM comments c WHERE c.user_id = u.id)::int AS comments_count,
                       (SELECT COUNT(*)
                          FROM user_lists ul
                          JOIN list_items li ON li.list_id = ul.id
                         WHERE ul.user_id = u.id AND ul.list_type = 'favorites')::int AS favorites_count,
                       (SELECT COUNT(*) FROM user_ratings r WHERE r.user_id = u.id)::int AS ratings_count
                FROM users u
                LEFT JOIN user_roles ur ON ur.user_id = u.id";
    }

    /** @return array{0: list<string>, 1: array<string, mixed>} */
    private function userConditions(string $query, ?string $role): array
    {
        $conditions = [];
        $params = [];
        $query = trim($query);
        if ($query !== '') {
            $conditions[] = "(u.email ILIKE :query_email OR COALESCE(u.display_name, '') ILIKE :query_name)";
            $pattern = '%' . $this->escapeLike($query) . '%';
            $params['query_email'] = $pattern;
            $params['query_name'] = $pattern;
        }

        if ($role !== null && $role !== '') {
            if ($role === 'user') {
                $conditions[] = 'ur.role IS NULL';
            } else {
                $conditions[] = 'ur.role = :role';
                $params['role'] = $role;
            }
        }

        return [$conditions, $params];
    }

    private function commentSelectSql(): string
    {
        return "SELECT c.id, c.user_id, c.media_type, c.source_id, c.body, c.media_title, c.media_year,
                       c.poster_path, c.status, c.created_at, c.updated_at, c.edited_at,
                       COALESCE(NULLIF(trim(u.display_name), ''), 'Пользователь') AS author_name,
                       u.email AS author_email
                FROM comments c
                JOIN users u ON u.id = c.user_id";
    }

    /** @return array{0: list<string>, 1: array<string, mixed>} */
    private function commentConditions(
        string $status,
        string $query,
        ?string $mediaType,
        ?int $sourceId,
    ): array {
        $conditions = [];
        $params = [];

        if ($status !== '' && $status !== 'all') {
            $conditions[] = 'c.status = :status';
            $params['status'] = $status;
        }

        $query = trim($query);
        if ($query !== '') {
            $conditions[] = "(c.body ILIKE :query_body OR c.media_title ILIKE :query_title"
                . " OR u.email ILIKE :query_email OR COALESCE(u.display_name, '') ILIKE :query_name)";
            $pattern = '%' . $this->escapeLike($query) . '%';
            $params['query_body'] = $pattern;
            $params['query_title'] = $pattern;
            $params['query_email'] = $pattern;
            $params['query_name'] = $pattern;
        }

        if ($mediaType !== null && $mediaType !== '') {
            $conditions[] = 'c.media_type = :media_type';
            $params['media_type'] = $mediaType;
        }

        if ($sourceId !== null && $sourceId > 0) {
            $conditions[] = 'c.source_id = :source_id';
            $params['source_id'] = $sourceId;
        }

        return [$conditions, $params];
    }

    /** @return array{0: list<string>, 1: array<string, mixed>} */
    private function auditConditions(?string $action, ?int $actorId): array
    {
        $conditions = [];
        $params = [];

        if ($action !== null && $action !== '') {
            $conditions[] = 'a.action = :action';
            $params['action'] = $action;
        }

        if ($actorId !== null && $actorId > 0) {
            $conditions[] = 'a.actor_user_id = :actor_id';
            $params['actor_id'] = $actorId;
        }

        return [$conditions, $params];
    }

    /** @param array<string, mixed> $row
     *  @return array<string, mixed>
     */
    private function normalizeUserRow(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'email' => (string) $row['email'],
            'display_name' => $row['display_name'] === null ? null : (string) $row['display_name'],
            'email_verified' => $row['email_verified_at'] !== null,
            'email_verified_at' => $row['email_verified_at'] === null ? null : (string) $row['email_verified_at'],
            'created_at' => (string) $row['created_at'],
            'session_version' => (int) ($row['session_version'] ?? 0),
            'role' => (string) ($row['role'] ?? 'user'),
            'comments_count' => (int) ($row['comments_count'] ?? 0),
            'favorites_count' => (int) ($row['favorites_count'] ?? 0),
            'ratings_count' => (int) ($row['ratings_count'] ?? 0),
        ];
    }

    /** @param array<string, mixed> $row
     *  @return array<string, mixed>
     */
    private function normalizeCommentRow(array $row): array
    {
        $authorEmail = (string) ($row['author_email'] ?? '');
        $parts = explode('@', $authorEmail, 2);
        $local = $parts[0] ?? '';
        $domain = $parts[1] ?? '';
        $maskedLocal = $local === '' ? '' : mb_substr($local, 0, 1) . str_repeat('*', max(1, mb_strlen($local) - 1));

        return [
            'id' => (int) $row['id'],
            'user_id' => (int) $row['user_id'],
            'author_name' => (string) ($row['author_name'] ?? 'Пользователь'),
            'author_email_masked' => $maskedLocal . ($domain !== '' ? '@' . $domain : ''),
            'media_type' => (string) $row['media_type'],
            'source_id' => (int) $row['source_id'],
            'media_title' => (string) $row['media_title'],
            'media_year' => $row['media_year'] === null ? null : (int) $row['media_year'],
            'poster_path' => $row['poster_path'] === null ? null : (string) $row['poster_path'],
            'body' => (string) $row['body'],
            'status' => (string) $row['status'],
            'created_at' => (string) $row['created_at'],
            'updated_at' => $row['updated_at'] === null ? null : (string) $row['updated_at'],
            'edited_at' => $row['edited_at'] === null ? null : (string) $row['edited_at'],
        ];
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
