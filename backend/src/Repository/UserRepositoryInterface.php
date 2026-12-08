<?php

declare(strict_types=1);

namespace App\Repository;

interface UserRepositoryInterface
{
    /** @return array{id: int, email: string, password_hash: string, display_name: ?string, email_verified_at: ?string, session_version: int, watch_tab_order: string}|null */
    public function findByEmail(string $email): ?array;

    /** @return array{id: int, email: string, display_name: ?string, email_verified_at: ?string} */
    public function create(string $email, string $passwordHash, ?string $displayName): array;

    /** @return array{id: int, email: string, display_name: ?string, watch_tab_order: string}|null */
    public function findPublicById(int $id): ?array;

    /** @return array{id: int, email: string, password_hash: string, display_name: ?string, email_verified_at: ?string, session_version: int, watch_tab_order: string}|null */
    public function findWithPasswordById(int $id): ?array;

    public function findSessionVersion(int $id): ?int;

    public function updateWatchTabOrder(int $id, string $order): void;

    /** Возраст аккаунта в секундах; null, если пользователь не найден. */
    public function findAccountAgeSeconds(int $id): ?int;

    public function deleteById(int $id): void;
}
