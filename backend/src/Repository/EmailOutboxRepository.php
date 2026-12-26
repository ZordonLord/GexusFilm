<?php

declare(strict_types=1);

namespace App\Repository;

use InvalidArgumentException;
use PDO;

final class EmailOutboxRepository implements EmailOutboxRepositoryInterface
{
    private const KINDS = ['verification', 'password_reset', 'already_registered'];

    public function __construct(private PDO $pdo)
    {
    }

    public function enqueue(string $kind, string $recipient, ?string $code = null): void
    {
        if (!in_array($kind, self::KINDS, true)) {
            throw new InvalidArgumentException('Unknown email outbox kind');
        }

        if ($recipient === '' || strlen($recipient) > 254) {
            throw new InvalidArgumentException('Invalid email outbox recipient');
        }

        if ($kind === 'already_registered') {
            $code = null;
        } elseif ($code === null || preg_match('/\A[0-9]{6}\z/', $code) !== 1) {
            throw new InvalidArgumentException('Invalid email outbox code');
        }

        $statement = $this->pdo->prepare(
            'INSERT INTO email_outbox (kind, recipient, code)
             VALUES (:kind, :recipient, :code)',
        );
        $statement->execute([
            'kind' => $kind,
            'recipient' => $recipient,
            'code' => $code,
        ]);
    }

    public function claimDue(int $limit = 20): array
    {
        $limit = max(1, min($limit, 100));
        $statement = $this->pdo->prepare(
            'WITH due AS (
                SELECT id
                FROM email_outbox
                WHERE status = \'pending\' AND available_at <= NOW()
                ORDER BY id
                FOR UPDATE SKIP LOCKED
                LIMIT :limit
             )
             UPDATE email_outbox AS outbox
             SET status = \'sending\',
                 locked_at = NOW(),
                 attempts = outbox.attempts + 1
             FROM due
             WHERE outbox.id = due.id
             RETURNING outbox.id, outbox.kind, outbox.recipient, outbox.code, outbox.attempts',
        );
        $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
        $statement->execute();

        $entries = [];
        foreach ($statement->fetchAll() as $row) {
            $entries[] = [
                'id' => (int) $row['id'],
                'kind' => (string) $row['kind'],
                'recipient' => (string) $row['recipient'],
                'code' => $row['code'] === null ? null : (string) $row['code'],
                'attempts' => (int) $row['attempts'],
            ];
        }

        usort($entries, static fn (array $left, array $right): int => $left['id'] <=> $right['id']);

        return $entries;
    }

    public function markSent(int $id): void
    {
        $statement = $this->pdo->prepare(
            'UPDATE email_outbox
             SET status = \'sent\',
                 sent_at = NOW(),
                 locked_at = NULL,
                 code = NULL,
                 last_error = NULL
             WHERE id = :id AND status = \'sending\'',
        );
        $statement->execute(['id' => $id]);
    }

    public function markFailed(int $id, string $errorClass, int $delaySeconds, bool $terminal): void
    {
        if ($terminal) {
            $statement = $this->pdo->prepare(
                'UPDATE email_outbox
                 SET status = \'failed\',
                     locked_at = NULL,
                     code = NULL,
                     last_error = :error
                 WHERE id = :id AND status = \'sending\'',
            );
            $statement->execute([
                'id' => $id,
                'error' => substr($errorClass, 0, 255),
            ]);

            return;
        }

        $delaySeconds = max(1, $delaySeconds);
        $statement = $this->pdo->prepare(
            "UPDATE email_outbox
             SET status = 'pending',
                 locked_at = NULL,
                 last_error = :error,
                 available_at = NOW() + INTERVAL '{$delaySeconds} seconds'
             WHERE id = :id AND status = 'sending'",
        );
        $statement->execute([
            'id' => $id,
            'error' => substr($errorClass, 0, 255),
        ]);
    }

    public function recoverStaleLocks(int $staleAfterSeconds = 300, int $maxAttempts = 3): int
    {
        $staleAfterSeconds = max(1, $staleAfterSeconds);
        $maxAttempts = max(1, $maxAttempts);

        $failed = $this->pdo->prepare(
            "UPDATE email_outbox
             SET status = 'failed',
                 locked_at = NULL,
                 code = NULL,
                 last_error = 'stale lock',
                 available_at = NOW()
             WHERE status = 'sending'
               AND attempts >= :max_attempts
               AND locked_at < NOW() - INTERVAL '{$staleAfterSeconds} seconds'
             RETURNING id",
        );
        $failed->execute(['max_attempts' => $maxAttempts]);

        $requeued = $this->pdo->prepare(
            "UPDATE email_outbox
             SET status = 'pending',
                 locked_at = NULL,
                 available_at = NOW()
             WHERE status = 'sending'
               AND locked_at < NOW() - INTERVAL '{$staleAfterSeconds} seconds'
             RETURNING id",
        );
        $requeued->execute();

        return count($failed->fetchAll()) + count($requeued->fetchAll());
    }

    public function prune(int $olderThanDays = 7): int
    {
        $olderThanDays = max(1, $olderThanDays);
        $statement = $this->pdo->prepare(
            "DELETE FROM email_outbox
             WHERE status IN ('sent', 'failed')
               AND created_at < NOW() - INTERVAL '{$olderThanDays} days'",
        );
        $statement->execute();

        return $statement->rowCount();
    }
}
