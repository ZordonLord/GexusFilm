<?php

declare(strict_types=1);

namespace App\Repository;

use App\Exception\ConflictException;
use PDO;
use PDOException;

final class UserRepository implements UserRepositoryInterface
{
    public function __construct(private PDO $pdo)
    {
    }

    public function findByEmail(string $email): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, email, password_hash, display_name, email_verified_at, session_version, watch_tab_order
             FROM users WHERE email = :email'
        );
        $statement->execute(['email' => $email]);
        $user = $statement->fetch();

        return $user === false ? null : $this->normalizeUser($user, true);
    }

    public function create(string $email, string $passwordHash, ?string $displayName): array
    {
        try {
            $statement = $this->pdo->prepare(
                'INSERT INTO users (email, password_hash, display_name)
                VALUES (:email, :password_hash, :display_name)
                 RETURNING id, email, display_name, email_verified_at'
            );
            $statement->execute([
                'email' => $email,
                'password_hash' => $passwordHash,
                'display_name' => $displayName,
            ]);

            return $this->normalizeUser($statement->fetch(), false);
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23505') {
                throw new ConflictException('Аккаунт с таким адресом уже существует', 0, $exception);
            }

            throw $exception;
        }
    }

    public function findPublicById(int $id): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, email, display_name, watch_tab_order FROM users WHERE id = :id'
        );
        $statement->execute(['id' => $id]);
        $user = $statement->fetch();

        return $user === false ? null : $this->normalizeUser($user, false);
    }

    public function findWithPasswordById(int $id): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, email, password_hash, display_name, email_verified_at, session_version, watch_tab_order
             FROM users WHERE id = :id'
        );
        $statement->execute(['id' => $id]);
        $user = $statement->fetch();

        return $user === false ? null : $this->normalizeUser($user, true);
    }

    public function findSessionVersion(int $id): ?int
    {
        $statement = $this->pdo->prepare('SELECT session_version FROM users WHERE id = :id');
        $statement->execute(['id' => $id]);
        $version = $statement->fetchColumn();

        return $version === false ? null : (int) $version;
    }

    public function updateWatchTabOrder(int $id, string $order): void
    {
        $statement = $this->pdo->prepare(
            'UPDATE users SET watch_tab_order = :order, updated_at = NOW() WHERE id = :id'
        );
        $statement->execute(['order' => $order, 'id' => $id]);
    }

    public function findAccountAgeSeconds(int $id): ?int
    {
        $statement = $this->pdo->prepare(
            'SELECT EXTRACT(EPOCH FROM (NOW() - created_at)) FROM users WHERE id = :id'
        );
        $statement->execute(['id' => $id]);
        $age = $statement->fetchColumn();

        return $age === false ? null : (int) $age;
    }

    public function deleteById(int $id): void
    {
        $this->pdo->beginTransaction();

        try {
            $statement = $this->pdo->prepare('SELECT email FROM users WHERE id = :id');
            $statement->execute(['id' => $id]);
            $email = $statement->fetchColumn();

            if ($email !== false) {
                $this->pdo->prepare('DELETE FROM password_reset_requests WHERE email = :email')
                    ->execute(['email' => $email]);
                $this->pdo->prepare('DELETE FROM pending_email_registrations WHERE email = :email')
                    ->execute(['email' => $email]);
                $this->pdo->prepare('DELETE FROM users WHERE id = :id')
                    ->execute(['id' => $id]);
                $this->pdo->prepare("DELETE FROM api_cache WHERE cache_key LIKE 'comments-latest:v1:%'")
                    ->execute();
            }

            $this->pdo->commit();
        } catch (\Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $exception;
        }
    }

    /** @param array<string, mixed> $user
     *  @return array{id: int, email: string, password_hash?: string, display_name: ?string, email_verified_at?: ?string, session_version?: int}
     */
    private function normalizeUser(array $user, bool $includePasswordHash): array
    {
        $result = [
            'id' => (int) $user['id'],
            'email' => (string) $user['email'],
            'display_name' => $user['display_name'] === null ? null : (string) $user['display_name'],
        ];

        if (array_key_exists('email_verified_at', $user)) {
            $result['email_verified_at'] = $user['email_verified_at'] === null
                ? null
                : (string) $user['email_verified_at'];
        }

        if (array_key_exists('session_version', $user)) {
            $result['session_version'] = (int) $user['session_version'];
        }

        if (array_key_exists('watch_tab_order', $user)) {
            $result['watch_tab_order'] = (string) ($user['watch_tab_order'] ?? 'official_first');
        }

        if ($includePasswordHash) {
            $result['password_hash'] = (string) $user['password_hash'];
        }

        return $result;
    }
}
