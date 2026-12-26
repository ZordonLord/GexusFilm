<?php

declare(strict_types=1);

namespace App\Repository;

interface RememberTokenRepositoryInterface
{
    /** @return array{selector: string, token: string, expires_at: int} */
    public function issue(int $userId, int $sessionVersion, int $ttlDays = 30): array;

    /** Продлевает срок действия активного токена; возвращает новый unix-срок или null. */
    public function extend(string $selector, int $ttlDays = 30): ?int;

    /** @return array{selector: string, user_id: int, session_version: int}|null */
    public function consume(string $cookieValue): ?array;

    public function revokeBySelector(string $selector): void;

    public function revokeAllForUser(int $userId): void;

    public function deleteExpired(): int;

    public function countExpired(): int;
}
