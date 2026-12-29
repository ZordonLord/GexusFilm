<?php

declare(strict_types=1);

namespace App\Repository;

use InvalidArgumentException;
use PDO;

class WatchAvailabilityRepository
{
    private const STATUSES = [
        'pending', 'checking', 'confirmed', 'possible', 'not_found', 'blocked', 'unknown',
    ];

    public function __construct(private PDO $pdo)
    {
    }

    /** @return array<string, array<string, mixed>> */
    public function findForMedia(string $mediaType, int $tmdbId, string $region): array
    {
        $statement = $this->pdo->prepare(
            "SELECT provider_key, status, found_url, matched_title, confidence, source, attempts,
                    checked_at, expires_at, last_error,
                    (status IN ('pending', 'checking') OR expires_at > NOW()) AS fresh
             FROM watch_availability_checks
             WHERE media_type = :media_type AND tmdb_id = :tmdb_id AND region = :region",
        );
        $statement->execute([
            'media_type' => $mediaType,
            'tmdb_id' => $tmdbId,
            'region' => $region,
        ]);

        $checks = [];
        foreach ($statement->fetchAll() as $row) {
            $checks[(string) $row['provider_key']] = [
                'status' => (string) $row['status'],
                'found_url' => $row['found_url'] === null ? null : (string) $row['found_url'],
                'matched_title' => $row['matched_title'] === null ? null : (string) $row['matched_title'],
                'confidence' => (int) $row['confidence'],
                'source' => (string) $row['source'],
                'attempts' => (int) $row['attempts'],
                'checked_at' => $row['checked_at'] === null ? null : (string) $row['checked_at'],
                'expires_at' => $row['expires_at'] === null ? null : (string) $row['expires_at'],
                'last_error' => $row['last_error'] === null ? null : (string) $row['last_error'],
                'fresh' => (bool) $row['fresh'],
            ];
        }

        return $checks;
    }

    public function countPending(): int
    {
        $value = $this->pdo->query("SELECT COUNT(*) FROM watch_availability_checks WHERE status = 'pending'")
            ->fetchColumn();

        return (int) $value;
    }

    /**
     * @param list<string> $providerKeys
     * @return int Количество добавленных или переоткрытых задач
     */
    public function enqueueDue(
        string $mediaType,
        int $tmdbId,
        string $region,
        array $providerKeys,
        int $maxPending,
    ): int {
        if ($providerKeys === [] || $this->countPending() >= max(1, $maxPending)) {
            return 0;
        }

        $statement = $this->pdo->prepare(
            "INSERT INTO watch_availability_checks (media_type, tmdb_id, region, provider_key, status)
             VALUES (:media_type, :tmdb_id, :region, :provider_key, 'pending')
             ON CONFLICT (media_type, tmdb_id, region, provider_key)
             DO UPDATE SET
                status = 'pending',
                available_at = NOW(),
                locked_at = NULL,
                last_error = NULL,
                updated_at = NOW()
             WHERE watch_availability_checks.status NOT IN ('pending', 'checking')
               AND watch_availability_checks.expires_at IS NOT NULL
               AND watch_availability_checks.expires_at <= NOW()",
        );

        $queued = 0;
        foreach ($providerKeys as $providerKey) {
            $statement->execute([
                'media_type' => $mediaType,
                'tmdb_id' => $tmdbId,
                'region' => $region,
                'provider_key' => $providerKey,
            ]);
            $queued += $statement->rowCount();
        }

        return $queued;
    }

    /** @return list<array<string, mixed>> */
    public function claimDue(int $limit = 20): array
    {
        $limit = max(1, min($limit, 100));
        $statement = $this->pdo->prepare(
            "WITH due AS (
                SELECT id
                FROM watch_availability_checks
                WHERE status = 'pending' AND available_at <= NOW()
                ORDER BY available_at, id
                FOR UPDATE SKIP LOCKED
                LIMIT :limit
             )
             UPDATE watch_availability_checks AS checks
             SET status = 'checking',
                 locked_at = NOW(),
                 attempts = checks.attempts + 1,
                 updated_at = NOW()
             FROM due
             WHERE checks.id = due.id
             RETURNING checks.id, checks.media_type, checks.tmdb_id, checks.region,
                       checks.provider_key, checks.attempts",
        );
        $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
        $statement->execute();

        $entries = [];
        foreach ($statement->fetchAll() as $row) {
            $entries[] = [
                'id' => (int) $row['id'],
                'media_type' => (string) $row['media_type'],
                'tmdb_id' => (int) $row['tmdb_id'],
                'region' => (string) $row['region'],
                'provider_key' => (string) $row['provider_key'],
                'attempts' => (int) $row['attempts'],
            ];
        }

        usort($entries, static fn (array $left, array $right): int => $left['id'] <=> $right['id']);

        return $entries;
    }

    public function complete(
        int $id,
        string $status,
        ?string $foundUrl,
        ?string $matchedTitle,
        int $confidence,
        int $ttlSeconds,
        ?string $lastError = null,
    ): void {
        if (!in_array($status, self::STATUSES, true) || $status === 'pending' || $status === 'checking') {
            throw new InvalidArgumentException('Unsupported watch availability status');
        }

        $statement = $this->pdo->prepare(
            "UPDATE watch_availability_checks
             SET status = :status,
                 found_url = :found_url,
                 matched_title = :matched_title,
                 confidence = :confidence,
                 checked_at = NOW(),
                 expires_at = NOW() + (CAST(:ttl_seconds AS integer) * INTERVAL '1 second'),
                 available_at = NOW(),
                 locked_at = NULL,
                 last_error = :last_error,
                 updated_at = NOW()
             WHERE id = :id AND status = 'checking'",
        );
        $statement->execute([
            'id' => $id,
            'status' => $status,
            'found_url' => $foundUrl,
            'matched_title' => $matchedTitle === null ? null : mb_substr($matchedTitle, 0, 255),
            'confidence' => max(0, min(100, $confidence)),
            'ttl_seconds' => max(1, $ttlSeconds),
            'last_error' => $lastError === null ? null : mb_substr($lastError, 0, 255),
        ]);
    }

    public function recoverStaleLocks(int $staleAfterSeconds = 300): int
    {
        $staleAfterSeconds = max(1, $staleAfterSeconds);
        $statement = $this->pdo->prepare(
            "UPDATE watch_availability_checks
             SET status = 'pending',
                 locked_at = NULL,
                 available_at = NOW(),
                 updated_at = NOW()
             WHERE status = 'checking'
               AND locked_at < NOW() - (CAST(:stale_after AS integer) * INTERVAL '1 second')",
        );
        $statement->execute(['stale_after' => $staleAfterSeconds]);

        return $statement->rowCount();
    }

    public function pruneOlderThanDays(int $days = 30): int
    {
        $days = max(1, $days);
        $statement = $this->pdo->prepare(
            "DELETE FROM watch_availability_checks
             WHERE status NOT IN ('pending', 'checking')
               AND updated_at < NOW() - (CAST(:days AS integer) * INTERVAL '1 day')",
        );
        $statement->execute(['days' => $days]);

        return $statement->rowCount();
    }
}
