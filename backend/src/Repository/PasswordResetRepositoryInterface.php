<?php

declare(strict_types=1);

namespace App\Repository;

interface PasswordResetRepositoryInterface
{
    public function issue(string $email, string $codeHash, int $ttlSeconds, int $cooldownSeconds): bool;

    /** @return array{code_hash: string, attempts: int}|null */
    public function findActiveCode(string $email): ?array;

    public function incrementAttempts(string $email): void;

    public function consumeAndResetPassword(string $email, string $codeHash, string $passwordHash): bool;
}
