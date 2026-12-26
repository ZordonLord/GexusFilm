<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Repository\RememberTokenRepositoryInterface;

final class RememberTokenRepositoryStub implements RememberTokenRepositoryInterface
{
    /** @var array<string, array{token: string, user_id: int, session_version: int, expires_at: int}> */
    public array $tokens = [];

    /** @var list<array{selector: string, token: string, user_id: int, session_version: int, expires_at: int}> */
    public array $issued = [];

    /** @var list<string> */
    public array $revoked = [];

    /** @var list<string> */
    public array $extended = [];

    public function issue(int $userId, int $sessionVersion, int $ttlDays = 30): array
    {
        $selector = bin2hex(random_bytes(16));
        $validator = bin2hex(random_bytes(32));
        $token = $selector . ':' . $validator;
        $expiresAt = time() + ($ttlDays * 86400);
        $this->tokens[$selector] = [
            'token' => $token,
            'user_id' => $userId,
            'session_version' => $sessionVersion,
            'expires_at' => $expiresAt,
        ];
        $this->issued[] = [
            'selector' => $selector,
            'token' => $token,
            'user_id' => $userId,
            'session_version' => $sessionVersion,
            'expires_at' => $expiresAt,
        ];

        return ['selector' => $selector, 'token' => $token, 'expires_at' => $expiresAt];
    }

    public function extend(string $selector, int $ttlDays = 30): ?int
    {
        if (!isset($this->tokens[$selector]) || $this->tokens[$selector]['expires_at'] <= time()) {
            return null;
        }

        $expiresAt = time() + ($ttlDays * 86400);
        $this->tokens[$selector]['expires_at'] = $expiresAt;
        $this->extended[] = $selector;

        return $expiresAt;
    }

    public function consume(string $cookieValue): ?array
    {
        $parts = explode(':', $cookieValue, 2);
        if (count($parts) !== 2) {
            return null;
        }
        [$selector, $validator] = $parts;
        $entry = $this->tokens[$selector] ?? null;
        if ($entry === null) {
            return null;
        }
        if ($entry['expires_at'] <= time()) {
            $this->revokeBySelector($selector);
            return null;
        }
        if (!hash_equals($entry['token'], $cookieValue) || !hash_equals($entry['token'], $selector . ':' . $validator)) {
            return null;
        }

        return [
            'selector' => $selector,
            'user_id' => $entry['user_id'],
            'session_version' => $entry['session_version'],
        ];
    }

    public function revokeBySelector(string $selector): void
    {
        unset($this->tokens[$selector]);
        $this->revoked[] = $selector;
    }

    public function revokeAllForUser(int $userId): void
    {
        foreach ($this->tokens as $selector => $entry) {
            if ($entry['user_id'] === $userId) {
                $this->revokeBySelector($selector);
            }
        }
    }

    public function deleteExpired(): int
    {
        $deleted = 0;
        foreach ($this->tokens as $selector => $entry) {
            if ($entry['expires_at'] <= time()) {
                unset($this->tokens[$selector]);
                $deleted++;
            }
        }

        return $deleted;
    }

    public function countExpired(): int
    {
        $count = 0;
        foreach ($this->tokens as $entry) {
            if ($entry['expires_at'] <= time()) {
                $count++;
            }
        }

        return $count;
    }
}
