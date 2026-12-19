<?php

declare(strict_types=1);

namespace App\Service;

use App\Exception\ConflictException;
use App\Exception\NotFoundException;
use App\Exception\ValidationException;
use App\Repository\AdminRepositoryInterface;
use App\Repository\UserRepositoryInterface;

final class AdminService
{
    private const ROLES = ['user', 'moderator', 'admin'];
    private const COMMENT_STATUSES = ['published', 'pending', 'hidden', 'deleted'];
    private const COMMENT_STATUS_TRANSITIONS = ['published', 'hidden', 'deleted'];
    private const CACHE_SCOPES = [
        'expired',
        'comments-latest',
        'favorites-stats',
        'search',
        'discover',
        'catalog',
        'details',
    ];

    public function __construct(
        private AdminRepositoryInterface $repository,
        private UserRepositoryInterface $users,
        private AdminAuditService $audit,
    ) {
    }

    /** @return array<string, mixed> */
    public function overview(bool $isAdmin): array
    {
        $stats = $this->repository->overviewStats();
        $commentStats = [
            'comments_published' => $stats['comments_published'],
            'comments_pending' => $stats['comments_pending'],
            'comments_hidden' => $stats['comments_hidden'],
            'comments_deleted' => $stats['comments_deleted'],
            'comments_total' => $stats['comments_total'],
        ];

        $result = [
            'stats' => $isAdmin ? $stats : $commentStats,
        ];

        if ($isAdmin) {
            $result['cache'] = $this->repository->cacheStats();
        }

        return $result;
    }

    /** @return array<string, mixed> */
    public function listUsers(string $query, ?string $role, int $page, int $perPage): array
    {
        $role = $role === null || trim($role) === '' ? null : trim($role);
        if ($role !== null && !in_array($role, self::ROLES, true)) {
            throw new ValidationException('Некорректный фильтр роли');
        }
        $query = trim($query);
        if (mb_strlen($query) > 100) {
            throw new ValidationException('Слишком длинный поисковый запрос');
        }

        [$page, $perPage, $offset] = $this->pagination($page, $perPage);
        $items = array_map(
            fn (array $user): array => $this->presentUser($user, true),
            $this->repository->adminListUsers($query, $role, $perPage, $offset),
        );
        $total = $this->repository->adminCountUsers($query, $role);

        return [
            'items' => $items,
            'pagination' => ['page' => $page, 'per_page' => $perPage, 'total' => $total],
        ];
    }

    /** @return array<string, mixed> */
    public function getUser(int $userId): array
    {
        $user = $this->repository->adminFindUser($userId);
        if ($user === null) {
            throw new NotFoundException('Пользователь не найден');
        }

        return $this->presentUser($user, false);
    }

    /** @return array<string, mixed> */
    public function setUserRole(int $actorId, int $userId, mixed $role, ?string $reason): array
    {
        if (!is_string($role) || !in_array($role, self::ROLES, true)) {
            throw new ValidationException('Выберите допустимую роль');
        }
        $reason = $this->normalizeReason($reason);

        $target = $this->repository->adminFindUser($userId);
        if ($target === null) {
            throw new NotFoundException('Пользователь не найден');
        }
        if ($userId === $actorId) {
            throw new ConflictException('Нельзя менять собственную роль администратора');
        }
        if ($role !== 'user' && !$target['email_verified']) {
            throw new ValidationException('Пользователь должен подтвердить email перед выдачей роли');
        }

        $previousRole = $target['role'];
        if ($role === 'user' && $previousRole === 'admin' && $this->repository->countRole('admin') <= 1) {
            throw new ConflictException('Нельзя снять последнего администратора');
        }

        if ($previousRole !== $role) {
            $this->repository->setRole($userId, $role === 'user' ? null : $role, $actorId);
            $this->audit->log(
                $actorId,
                'user.role_changed',
                'user',
                $userId,
                $reason,
                ['from' => $previousRole, 'to' => $role],
            );
        }

        return $this->getUser($userId);
    }

    /** @return array{session_version: int} */
    public function revokeUserSessions(int $actorId, int $userId, ?string $reason): array
    {
        $this->requireTargetUser($userId);
        $reason = $this->normalizeReason($reason);
        $version = $this->repository->incrementSessionVersion($userId);
        $this->audit->log($actorId, 'user.sessions_revoked', 'user', $userId, $reason, [
            'session_version' => $version,
        ]);

        return ['session_version' => $version];
    }

    public function deleteUser(int $actorId, int $userId, ?string $reason): void
    {
        $target = $this->requireTargetUser($userId);
        if ($userId === $actorId) {
            throw new ConflictException('Нельзя удалить собственный аккаунт из админки');
        }
        if ($target['role'] === 'admin' && $this->repository->countRole('admin') <= 1) {
            throw new ConflictException('Нельзя удалить последнего администратора');
        }

        $reason = $this->normalizeReason($reason);
        $this->users->deleteById($userId);
        $this->audit->log($actorId, 'user.deleted', 'user', $userId, $reason, [
            'email_masked' => $this->maskEmail((string) $target['email']),
            'role' => $target['role'],
        ]);
    }

    /** @param array<string, mixed> $filters
     *  @return array<string, mixed>
     */
    public function listComments(array $filters): array
    {
        $status = (string) ($filters['status'] ?? 'all');
        if ($status !== 'all' && !in_array($status, self::COMMENT_STATUSES, true)) {
            throw new ValidationException('Некорректный статус комментария');
        }
        $query = trim((string) ($filters['query'] ?? ''));
        if (mb_strlen($query) > 100) {
            throw new ValidationException('Слишком длинный поисковый запрос');
        }
        $mediaType = $filters['media_type'] ?? null;
        if ($mediaType !== null && $mediaType !== '' && !in_array($mediaType, ['movie', 'tv'], true)) {
            throw new ValidationException('Некорректный тип медиа');
        }
        $mediaType = is_string($mediaType) && $mediaType !== '' ? $mediaType : null;
        $sourceId = isset($filters['source_id']) && $filters['source_id'] !== ''
            ? max(0, (int) $filters['source_id'])
            : null;
        if ($sourceId !== null && $sourceId === 0) {
            throw new ValidationException('Некорректный ID медиа');
        }

        [$page, $perPage, $offset] = $this->pagination(
            (int) ($filters['page'] ?? 1),
            (int) ($filters['per_page'] ?? 25),
        );

        $items = $this->repository->adminListComments($status, $query, $mediaType, $sourceId, $perPage, $offset);
        $total = $this->repository->adminCountComments($status, $query, $mediaType, $sourceId);
        $counts = $this->repository->commentStatusCounts();

        return [
            'items' => $items,
            'counts' => $counts,
            'pagination' => ['page' => $page, 'per_page' => $perPage, 'total' => $total],
        ];
    }

    /** @return array<string, mixed> */
    public function setCommentStatus(int $actorId, int $commentId, mixed $status, ?string $reason): array
    {
        if (!is_string($status) || !in_array($status, self::COMMENT_STATUS_TRANSITIONS, true)) {
            throw new ValidationException('Выберите допустимый статус комментария');
        }
        $reason = $this->normalizeReason($reason);
        $before = $this->repository->adminFindComment($commentId);
        if ($before === null) {
            throw new NotFoundException('Комментарий не найден');
        }

        $updated = $this->repository->adminSetCommentStatus($commentId, $status);
        if ($updated === null) {
            throw new NotFoundException('Комментарий не найден');
        }

        if ($before['status'] !== $status) {
            $this->audit->log($actorId, 'comment.status_changed', 'comment', $commentId, $reason, [
                'from' => $before['status'],
                'to' => $status,
            ]);
        }

        return $updated;
    }

    /** @return array<string, mixed> */
    public function cacheStats(): array
    {
        return $this->repository->cacheStats();
    }

    /** @return array{scope: string, deleted: int} */
    public function purgeCache(int $actorId, mixed $scope, ?string $reason): array
    {
        if (!is_string($scope) || !in_array($scope, self::CACHE_SCOPES, true)) {
            throw new ValidationException('Выберите допустимую область очистки кэша');
        }
        $reason = $this->normalizeReason($reason);
        $deleted = $this->repository->purgeCache($scope);
        $this->audit->log($actorId, 'cache.purged', 'cache', null, $reason, [
            'scope' => $scope,
            'deleted' => $deleted,
        ]);

        return ['scope' => $scope, 'deleted' => $deleted];
    }

    /** @param array<string, mixed> $filters
     *  @return array<string, mixed>
     */
    public function listAudit(array $filters): array
    {
        $action = isset($filters['action']) && is_string($filters['action']) ? $filters['action'] : null;
        $actorId = isset($filters['actor_id']) && $filters['actor_id'] !== ''
            ? max(0, (int) $filters['actor_id'])
            : null;
        if ($actorId === 0) {
            $actorId = null;
        }

        return $this->audit->list($action, $actorId, (int) ($filters['page'] ?? 1), (int) ($filters['per_page'] ?? 30));
    }

    /** @return array<string, mixed> */
    private function requireTargetUser(int $userId): array
    {
        $target = $this->repository->adminFindUser($userId);
        if ($target === null) {
            throw new NotFoundException('Пользователь не найден');
        }

        return $target;
    }

    /** @param array<string, mixed> $user
     *  @return array<string, mixed>
     */
    private function presentUser(array $user, bool $maskEmail): array
    {
        $email = (string) $user['email'];
        $presented = [
            'id' => $user['id'],
            'email' => $maskEmail ? $this->maskEmail($email) : $email,
            'email_masked' => $this->maskEmail($email),
            'display_name' => $user['display_name'],
            'email_verified' => $user['email_verified'],
            'created_at' => $user['created_at'],
            'role' => $user['role'],
            'comments_count' => $user['comments_count'],
            'favorites_count' => $user['favorites_count'],
            'ratings_count' => $user['ratings_count'],
        ];

        if (!$maskEmail) {
            $presented['email_verified_at'] = $user['email_verified_at'];
            $presented['session_version'] = $user['session_version'];
        }

        return $presented;
    }

    private function maskEmail(string $email): string
    {
        $parts = explode('@', $email, 2);
        $local = $parts[0] ?? '';
        $domain = $parts[1] ?? '';
        $maskedLocal = $local === ''
            ? ''
            : mb_substr($local, 0, 1) . str_repeat('*', max(1, mb_strlen($local) - 1));

        return $maskedLocal . ($domain !== '' ? '@' . $domain : '');
    }

    private function normalizeReason(?string $reason): ?string
    {
        if ($reason === null) {
            return null;
        }
        $reason = trim($reason);
        if ($reason === '') {
            return null;
        }
        if (mb_strlen($reason) > 300) {
            throw new ValidationException('Причина не должна превышать 300 символов');
        }

        return $reason;
    }

    /** @return array{0: int, 1: int, 2: int} */
    private function pagination(int $page, int $perPage): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));

        return [$page, $perPage, ($page - 1) * $perPage];
    }
}
