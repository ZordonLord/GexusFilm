<?php

declare(strict_types=1);

namespace App\Repository;

use InvalidArgumentException;
use PDO;

final class RememberTokenRepository implements RememberTokenRepositoryInterface
{
    public function __construct(private PDO $pdo)
    {
    }

    public function issue(int $userId, int $sessionVersion, int $ttlDays = 30): array
    {
        if ($userId < 1 || $sessionVersion < 0 || $ttlDays < 1) {
            throw new InvalidArgumentException('Некорректные параметры запоминания входа');
        }

        $selector = bin2hex(random_bytes(16));
        $validator = bin2hex(random_bytes(32));
        $expiresAt = time() + ($ttlDays * 86400);
        $statement = $this->pdo->prepare(
            'INSERT INTO remember_tokens (selector, validator_hash, user_id, session_version, expires_at)
             VALUES (:selector, :validator_hash, :user_id, :session_version, :expires_at)'
        );
        $statement->execute([
            'selector' => $selector,
            'validator_hash' => hash('sha256', $validator),
            'user_id' => $userId,
            'session_version' => $sessionVersion,
            'expires_at' => gmdate('Y-m-d H:i:sP', $expiresAt),
        ]);

        return [
            'selector' => $selector,
            'token' => $selector . ':' . $validator,
            'expires_at' => $expiresAt,
        ];
    }

    public function extend(string $selector, int $ttlDays = 30): ?int
    {
        if (preg_match('/^[a-f0-9]{32}$/', $selector) !== 1 || $ttlDays < 1) {
            return null;
        }

        $expiresAt = time() + ($ttlDays * 86400);
        $statement = $this->pdo->prepare(
            'UPDATE remember_tokens
             SET expires_at = :expires_at, last_used_at = NOW()
             WHERE selector = :selector AND expires_at > NOW()'
        );
        $statement->execute([
            'expires_at' => gmdate('Y-m-d H:i:sP', $expiresAt),
            'selector' => $selector,
        ]);

        return $statement->rowCount() > 0 ? $expiresAt : null;
    }

    public function consume(string $cookieValue): ?array
    {
        $parts = explode(':', $cookieValue, 2);
        if (count($parts) !== 2) {
            return null;
        }

        [$selector, $validator] = $parts;
        if (preg_match('/^[a-f0-9]{32}$/', $selector) !== 1 || preg_match('/^[a-f0-9]{64}$/', $validator) !== 1) {
            return null;
        }

        $statement = $this->pdo->prepare(
            'SELECT selector, user_id, session_version, validator_hash, (expires_at <= NOW()) AS expired
             FROM remember_tokens WHERE selector = :selector'
        );
        $statement->execute(['selector' => $selector]);
        $row = $statement->fetch();
        if ($row === false) {
            return null;
        }

        if (in_array($row['expired'], [true, 1, '1', 't', 'true'], true)) {
            $this->revokeBySelector($selector);
            return null;
        }

        if (!hash_equals((string) $row['validator_hash'], hash('sha256', $validator))) {
            return null;
        }

        return [
            'selector' => (string) $row['selector'],
            'user_id' => (int) $row['user_id'],
            'session_version' => (int) $row['session_version'],
        ];
    }

    public function revokeBySelector(string $selector): void
    {
        if (preg_match('/^[a-f0-9]{32}$/', $selector) !== 1) {
            return;
        }

        $this->pdo->prepare('DELETE FROM remember_tokens WHERE selector = :selector')
            ->execute(['selector' => $selector]);
    }

    public function revokeAllForUser(int $userId): void
    {
        $this->pdo->prepare('DELETE FROM remember_tokens WHERE user_id = :user_id')
            ->execute(['user_id' => $userId]);
    }

    public function deleteExpired(): int
    {
        $statement = $this->pdo->prepare('DELETE FROM remember_tokens WHERE expires_at <= NOW()');

        return $statement->execute() ? $statement->rowCount() : 0;
    }

    public function countExpired(): int
    {
        $statement = $this->pdo->query('SELECT COUNT(*) FROM remember_tokens WHERE expires_at <= NOW()');
        $count = $statement === false ? false : $statement->fetchColumn();

        return $count === false ? 0 : (int) $count;
    }
}
