<?php

declare(strict_types=1);

namespace App\Repository;

use PDO;
use Throwable;

final class EmailVerificationRepository implements EmailVerificationRepositoryInterface
{
    public function __construct(private PDO $pdo)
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
        $this->pdo->exec('DELETE FROM pending_email_registrations WHERE expires_at <= NOW()');
        $statement = $this->pdo->prepare(
            'INSERT INTO pending_email_registrations
                (email, password_hash, display_name, code_hash, expires_at)
             VALUES
                (:email, :password_hash, :display_name, :code_hash,
                 NOW() + (:ttl_seconds * INTERVAL \'1 second\'))
             ON CONFLICT (email) DO UPDATE
             SET password_hash = EXCLUDED.password_hash,
                 display_name = EXCLUDED.display_name,
                 code_hash = EXCLUDED.code_hash,
                 expires_at = EXCLUDED.expires_at,
                 attempts = 0,
                 created_at = NOW()
             WHERE pending_email_registrations.created_at
                 <= NOW() - (:cooldown_seconds * INTERVAL \'1 second\')
             RETURNING email',
        );
        $statement->execute([
            'email' => $email,
            'password_hash' => $passwordHash,
            'display_name' => $displayName,
            'code_hash' => $codeHash,
            'ttl_seconds' => $ttlSeconds,
            'cooldown_seconds' => $cooldownSeconds,
        ]);

        return $statement->fetchColumn() !== false;
    }

    public function reissueCode(string $email, string $codeHash, int $ttlSeconds, int $cooldownSeconds): bool
    {
        $statement = $this->pdo->prepare(
            'UPDATE pending_email_registrations
             SET code_hash = :code_hash,
                 expires_at = NOW() + (:ttl_seconds * INTERVAL \'1 second\'),
                 attempts = 0,
                 created_at = NOW()
             WHERE email = :email
               AND created_at <= NOW() - (:cooldown_seconds * INTERVAL \'1 second\')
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
            'SELECT code_hash, password_hash, display_name, attempts
             FROM pending_email_registrations
             WHERE email = :email AND expires_at > NOW() AND attempts < 5',
        );
        $statement->execute(['email' => $email]);
        $code = $statement->fetch();

        return $code === false
            ? null
            : [
                'code_hash' => (string) $code['code_hash'],
                'password_hash' => (string) $code['password_hash'],
                'display_name' => $code['display_name'] === null ? null : (string) $code['display_name'],
                'attempts' => (int) $code['attempts'],
            ];
    }

    public function incrementAttempts(string $email): void
    {
        $statement = $this->pdo->prepare(
            'UPDATE pending_email_registrations
             SET attempts = attempts + 1
             WHERE email = :email AND attempts < 5',
        );
        $statement->execute(['email' => $email]);
    }

    public function consumeAndCreateUser(string $email, string $codeHash): bool
    {
        try {
            $this->pdo->beginTransaction();
            $consume = $this->pdo->prepare(
                'DELETE FROM pending_email_registrations
                 WHERE email = :email AND code_hash = :code_hash
                   AND expires_at > NOW() AND attempts < 5
                 RETURNING password_hash, display_name',
            );
            $consume->execute(['email' => $email, 'code_hash' => $codeHash]);
            $pendingRegistration = $consume->fetch();

            if ($pendingRegistration === false) {
                $this->pdo->rollBack();
                return false;
            }

            $createUser = $this->pdo->prepare(
                'INSERT INTO users (email, password_hash, display_name, email_verified_at)
                 VALUES (:email, :password_hash, :display_name, NOW())
                 ON CONFLICT (email) DO NOTHING
                 RETURNING id',
            );
            $createUser->execute([
                'email' => $email,
                'password_hash' => (string) $pendingRegistration['password_hash'],
                'display_name' => $pendingRegistration['display_name'],
            ]);

            if ($createUser->fetchColumn() === false) {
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
