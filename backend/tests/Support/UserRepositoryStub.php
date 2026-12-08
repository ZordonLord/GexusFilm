<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Repository\UserRepositoryInterface;

final class UserRepositoryStub implements UserRepositoryInterface
{
    /** @var array<string, mixed>|null */
    public ?array $storedUser = null;

    public ?int $sessionVersion = 0;

    public int $accountAgeSeconds = 2592000;

    public function findByEmail(string $email): ?array
    {
        return $this->storedUser !== null && $this->storedUser['email'] === $email
            ? $this->storedUser
            : null;
    }

    public function create(string $email, string $passwordHash, ?string $displayName): array
    {
        $this->storedUser = [
            'id' => 1,
            'email' => $email,
            'password_hash' => $passwordHash,
            'display_name' => $displayName,
            'email_verified_at' => null,
        ];

        return ['id' => 1, 'email' => $email, 'display_name' => $displayName, 'email_verified_at' => null];
    }

    public function findPublicById(int $id): ?array
    {
        if ($this->storedUser === null || $this->storedUser['id'] !== $id) {
            return null;
        }

        return [
            'id' => $id,
            'email' => $this->storedUser['email'],
            'display_name' => $this->storedUser['display_name'],
            'watch_tab_order' => $this->storedUser['watch_tab_order'] ?? 'official_first',
        ];
    }

    public function findWithPasswordById(int $id): ?array
    {
        if ($this->storedUser === null || $this->storedUser['id'] !== $id) {
            return null;
        }

        return [
            'id' => $id,
            'email' => $this->storedUser['email'],
            'password_hash' => $this->storedUser['password_hash'],
            'display_name' => $this->storedUser['display_name'],
            'email_verified_at' => $this->storedUser['email_verified_at'] ?? null,
            'session_version' => $this->sessionVersion ?? 0,
            'watch_tab_order' => $this->storedUser['watch_tab_order'] ?? 'official_first',
        ];
    }

    public function updateWatchTabOrder(int $id, string $order): void
    {
        if ($this->storedUser !== null && $this->storedUser['id'] === $id) {
            $this->storedUser['watch_tab_order'] = $order;
        }
    }

    public function findAccountAgeSeconds(int $id): ?int
    {
        if ($this->storedUser === null || $this->storedUser['id'] !== $id) {
            return null;
        }

        return $this->accountAgeSeconds;
    }

    public function deleteById(int $id): void
    {
        if ($this->storedUser !== null && $this->storedUser['id'] === $id) {
            $this->storedUser = null;
            $this->sessionVersion = null;
        }
    }

    public function findSessionVersion(int $id): ?int
    {
        if ($this->storedUser === null || $this->storedUser['id'] !== $id) {
            return null;
        }

        return $this->sessionVersion;
    }
}
