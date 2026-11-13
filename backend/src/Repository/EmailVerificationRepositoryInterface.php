<?php

declare(strict_types=1);

namespace App\Repository;

interface EmailVerificationRepositoryInterface
{
    public function issueRegistration(
        string $email,
        string $passwordHash,
        ?string $displayName,
        string $codeHash,
        int $ttlSeconds,
        int $cooldownSeconds,
    ): bool;

    public function reissueCode(string $email, string $codeHash, int $ttlSeconds, int $cooldownSeconds): bool;

    /** @return array{code_hash: string, password_hash: string, display_name: ?string, attempts: int}|null */
    public function findActiveCode(string $email): ?array;

    public function incrementAttempts(string $email): void;

    public function consumeAndCreateUser(string $email, string $codeHash): bool;
}
