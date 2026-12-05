<?php

declare(strict_types=1);

namespace App\Repository;

use PDO;
use Throwable;

final class PasswordResetRepository implements PasswordResetRepositoryInterface
{
    public function __construct(private PDO $pdo)
    {
    }

    public function issue(string $email, string $codeHash, int $ttlSeconds, int $cooldownSeconds): bool
    {
        $this->pdo->exec('DELETE FROM password_reset_requests WHERE expires_at <= NOW()');
        $statement = $this->pdo->prepare(
            'INSERT INTO password_reset_requests (email, code_hash, expires_at)
             VALUES (:email, :code_hash, NOW() + (:ttl_seconds * INTERVAL \'1 second\'))
             ON CONFLICT (email) DO UPDATE
             SET code_hash = EXCLUDED.code_hash,
                 expires_at = EXCLUDED.expires_at,
                 attempts = 0,
                 created_at = NOW()
             WHERE password_reset_requests.created_at
                 <= NOW() - (:cooldown_seconds * INTERVAL \'1 second\')
             RETURNING email',
        );
        $statement->execute([
            'email' => $email,
            'code_hash' => $codeHash,
            'ttl_seconds' => $ttlSeconds,
            'cooldown_seconds' => $cooldownSeconds,
        ]);

        return $statement->fetchColumn() !== false;
    }

    public function findActiveCode(string $email): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT code_hash, attempts
             FROM password_reset_requests
             WHERE email = :email AND expires_at > NOW() AND attempts < 5',
        );
        $statement->execute(['email' => $email]);
        $code = $statement->fetch();

        return $code === false
            ? null
            : [
                'code_hash' => (string) $code['code_hash'],
                'attempts' => (int) $code['attempts'],
            ];
    }

    public function incrementAttempts(string $email): void
    {
        $statement = $this->pdo->prepare(
            'UPDATE password_reset_requests
             SET attempts = attempts + 1
             WHERE email = :email AND attempts < 5',
        );
        $statement->execute(['email' => $email]);
    }

    public function consumeAndResetPassword(string $email, string $codeHash, string $passwordHash): bool
    {
        try {
            $this->pdo->beginTransaction();
            $consume = $this->pdo->prepare(
                'DELETE FROM password_reset_requests
                 WHERE email = :email AND code_hash = :code_hash
                   AND expires_at > NOW() AND attempts < 5
                 RETURNING email',
            );
            $consume->execute(['email' => $email, 'code_hash' => $codeHash]);

            if ($consume->fetchColumn() === false) {
                $this->pdo->rollBack();
                return false;
            }

            $update = $this->pdo->prepare(
                'UPDATE users
                 SET password_hash = :password_hash,
                     session_version = session_version + 1,
                     updated_at = NOW()
                 WHERE email = :email
                 RETURNING id',
            );
            $update->execute(['email' => $email, 'password_hash' => $passwordHash]);

            if ($update->fetchColumn() === false) {
                $this->pdo->rollBack();
                return false;
            }

            $this->pdo->commit();
            return true;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $exception;
        }
    }
}
