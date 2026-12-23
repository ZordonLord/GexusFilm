<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Repository\AdminRepositoryInterface;

final class AdminRepositoryStub implements AdminRepositoryInterface
{
    /** @var array<int, string> */
    public array $roles = [];

    /** @var array<int, array<string, mixed>> */
    public array $users = [];

    /** @var list<array<string, mixed>> */
    public array $auditEntries = [];

    /** @var array<string, int> */
    public array $stats = [];

    /** @var array<string, mixed> */
    public array $cacheData = [
        'total_rows' => 0,
        'active_rows' => 0,
        'expired_rows' => 0,
        'payload_bytes' => 0,
        'next_expiry' => null,
        'last_updated' => null,
        'namespaces' => [],
    ];

    public int $purgeCount = 2;

    public ?string $lastPurgeScope = null;

    public function findRole(int $userId): ?string
    {
        return $this->roles[$userId] ?? null;
    }

    public function setRole(int $userId, ?string $role, ?int $grantedBy): void
    {
        if ($role === null) {
            unset($this->roles[$userId]);
        } else {
            $this->roles[$userId] = $role;
        }
        if (isset($this->users[$userId])) {
            $this->users[$userId]['role'] = $role ?? 'user';
        }
    }

    public function countRole(string $role): int
    {
        return count(array_filter($this->roles, static fn (string $value): bool => $value === $role));
    }

    public function adminFindUser(int $userId): ?array
    {
        return $this->users[$userId] ?? null;
    }

    public function adminListUsers(string $query, ?string $role, int $limit, int $offset): array
    {
        $items = array_values($this->users);
        if ($role !== null) {
            $items = array_values(array_filter(
                $items,
                static fn (array $user): bool => $user['role'] === $role,
            ));
        }

        return array_slice($items, $offset, $limit);
    }

    public function adminCountUsers(string $query, ?string $role): int
    {
        return count($this->adminListUsers($query, $role, 1000, 0));
    }

    public function incrementSessionVersion(int $userId): int
    {
        if (!isset($this->users[$userId])) {
            return 0;
        }
        $this->users[$userId]['session_version'] = (int) $this->users[$userId]['session_version'] + 1;

        return (int) $this->users[$userId]['session_version'];
    }

    public function adminListComments(
        string $status,
        string $query,
        ?string $mediaType,
        ?int $sourceId,
        int $limit,
        int $offset,
    ): array {
        return [];
    }

    public function adminCountComments(
        string $status,
        string $query,
        ?string $mediaType,
        ?int $sourceId,
    ): int {
        return 0;
    }

    public function adminFindComment(int $commentId): ?array
    {
        return null;
    }

    public function adminSetCommentStatus(int $commentId, string $status): ?array
    {
        return null;
    }

    public function commentStatusCounts(): array
    {
        return ['published' => 0, 'pending' => 0, 'hidden' => 0, 'deleted' => 0];
    }

    public function cacheStats(): array
    {
        return $this->cacheData;
    }

    public function purgeCache(string $scope): int
    {
        $this->lastPurgeScope = $scope;

        return $this->purgeCount;
    }

    public function purgeExpiredCacheBatches(int $batchSize = 10000): int
    {
        return 0;
    }

    public function recordAudit(array $entry): void
    {
        $this->auditEntries[] = $entry;
    }

    public function listAudit(?string $action, ?int $actorId, int $limit, int $offset): array
    {
        return array_slice($this->auditEntries, $offset, $limit);
    }

    public function countAudit(?string $action, ?int $actorId): int
    {
        return count($this->auditEntries);
    }

    public function overviewStats(): array
    {
        return $this->stats + [
            'users_total' => count($this->users),
            'users_verified' => count($this->users),
            'users_new_7d' => 0,
            'admins' => $this->countRole('admin'),
            'moderators' => $this->countRole('moderator'),
            'comments_published' => 0,
            'comments_pending' => 0,
            'comments_hidden' => 0,
            'comments_deleted' => 0,
            'comments_total' => 0,
        ];
    }
}
