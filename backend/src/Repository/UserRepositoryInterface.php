<?php

declare(strict_types=1);

namespace App\Repository;

interface UserRepositoryInterface
{
    /** @return array{id: int, email: string, password_hash: string, display_name: ?string, email_verified_at: ?string, session_version: int}|null */
    public function findByEmail(string $email): ?array;

    /** @return array{id: int, email: string, display_name: ?string, email_verified_at: ?string} */
    public function create(string $email, string $passwordHash, ?string $displayName): array;

    /** @return array{id: int, email: string, display_name: ?string}|null */
    public function findPublicById(int $id): ?array;

    public function findSessionVersion(int $id): ?int;
}
