<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Repository\EmailVerificationRepositoryInterface;

final class EmailVerificationRepositoryStub implements EmailVerificationRepositoryInterface
{
    /** @var array{email: string, password_hash: string, display_name: ?string, code_hash: string, attempts: int}|null */
    public ?array $pendingRegistration = null;
    public int $failedAttempts = 0;
    public bool $allowIssue = true;

    public function __construct(private ?UserRepositoryStub $users = null)
    {
    }

    public function issueRegistration(
        string $email,
        string $passwordHash,
        ?string $displayName,
        string $codeHash,
        int $ttlSeconds,
        int $cooldownSeconds,
    ): bool {
        if (!$this->allowIssue) {
            return false;
        }

        $this->pendingRegistration = [
            'email' => $email,
            'password_hash' => $passwordHash,
            'display_name' => $displayName,
            'code_hash' => $codeHash,
            'attempts' => 0,
        ];
        return true;
    }

    public function reissueCode(string $email, string $codeHash, int $ttlSeconds, int $cooldownSeconds): bool
    {
        if (!$this->allowIssue || $this->pendingRegistration === null || $this->pendingRegistration['email'] !== $email) {
            return false;
        }

        $this->pendingRegistration['code_hash'] = $codeHash;
        $this->pendingRegistration['attempts'] = 0;
        return true;
    }

    public function findActiveCode(string $email): ?array
    {
        if (
            $this->pendingRegistration === null
            || $this->pendingRegistration['email'] !== $email
            || $this->pendingRegistration['attempts'] >= 5
        ) {
            return null;
        }

        return [
            'code_hash' => $this->pendingRegistration['code_hash'],
            'password_hash' => $this->pendingRegistration['password_hash'],
            'display_name' => $this->pendingRegistration['display_name'],
            'attempts' => $this->pendingRegistration['attempts'],
        ];
    }

    public function incrementAttempts(string $email): void
    {
        $this->failedAttempts++;
        if ($this->pendingRegistration !== null) {
            $this->pendingRegistration['attempts']++;
        }
    }

    public function consumeAndCreateUser(string $email, string $codeHash): bool
    {
        if (
            $this->pendingRegistration === null
            || $this->pendingRegistration['email'] !== $email
            || !hash_equals($this->pendingRegistration['code_hash'], $codeHash)
            || $this->pendingRegistration['attempts'] >= 5
            || $this->users === null
            || $this->users->storedUser !== null
        ) {
            return false;
        }

        $pending = $this->pendingRegistration;
        $this->users->create($email, $pending['password_hash'], $pending['display_name']);
        $this->users->storedUser['email_verified_at'] = '2026-01-01 00:00:00+00';
        $this->pendingRegistration = null;

        return true;
    }
}
