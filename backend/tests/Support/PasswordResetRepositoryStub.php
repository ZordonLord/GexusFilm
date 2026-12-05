<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Repository\PasswordResetRepositoryInterface;

final class PasswordResetRepositoryStub implements PasswordResetRepositoryInterface
{
    /** @var array{email: string, code_hash: string, ttl: int, cooldown: int}|null */
    public ?array $issued = null;

    /** @var array{code_hash: string, attempts: int}|null */
    public ?array $activeCode = null;

    public bool $consumeResult = true;

    public int $attemptsIncremented = 0;

    public int $consumeCalls = 0;

    public ?string $passwordHash = null;

    public function issue(string $email, string $codeHash, int $ttlSeconds, int $cooldownSeconds): bool
    {
        $this->issued = [
            'email' => $email,
            'code_hash' => $codeHash,
            'ttl' => $ttlSeconds,
            'cooldown' => $cooldownSeconds,
        ];

        return true;
    }

    public function findActiveCode(string $email): ?array
    {
        return $this->activeCode;
    }

    public function incrementAttempts(string $email): void
    {
        $this->attemptsIncremented++;
    }

    public function consumeAndResetPassword(string $email, string $codeHash, string $passwordHash): bool
    {
        $this->consumeCalls++;
        $this->passwordHash = $passwordHash;

        return $this->consumeResult;
    }
}
