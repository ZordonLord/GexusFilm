<?php

declare(strict_types=1);

namespace App\Repository;

interface AdminRepositoryInterface extends UserRoleReaderInterface
{
    public function setRole(int $userId, ?string $role, ?int $grantedBy): void;

    public function countRole(string $role): int;

    /** @return array<string, mixed>|null */
    public function adminFindUser(int $userId): ?array;

    /** @return list<array<string, mixed>> */
    public function adminListUsers(string $query, ?string $role, int $limit, int $offset): array;

    public function adminCountUsers(string $query, ?string $role): int;

    public function incrementSessionVersion(int $userId): int;

    /** @return list<array<string, mixed>> */
    public function adminListComments(
        string $status,
        string $query,
        ?string $mediaType,
        ?int $sourceId,
        int $limit,
        int $offset,
    ): array;

    public function adminCountComments(
        string $status,
        string $query,
        ?string $mediaType,
        ?int $sourceId,
    ): int;

    /** @return array<string, mixed>|null */
    public function adminFindComment(int $commentId): ?array;

    /** @return array<string, mixed>|null */
    public function adminSetCommentStatus(int $commentId, string $status): ?array;

    /** @return array<string, int> */
    public function commentStatusCounts(): array;

    /** @return array<string, mixed> */
    public function cacheStats(): array;

    public function purgeCache(string $scope): int;

    public function purgeExpiredCacheBatches(int $batchSize = 10000): int;

    /** @param array<string, mixed> $entry */
    public function recordAudit(array $entry): void;

    /** @return list<array<string, mixed>> */
    public function listAudit(?string $action, ?int $actorId, int $limit, int $offset): array;

    public function countAudit(?string $action, ?int $actorId): int;

    /** @return array<string, int> */
    public function overviewStats(): array;
}
