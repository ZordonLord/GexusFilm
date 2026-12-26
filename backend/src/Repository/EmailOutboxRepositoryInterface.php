<?php

declare(strict_types=1);

namespace App\Repository;

interface EmailOutboxRepositoryInterface
{
    public function enqueue(string $kind, string $recipient, ?string $code = null): void;

    /** @return list<array{id: int, kind: string, recipient: string, code: ?string, attempts: int}> */
    public function claimDue(int $limit = 20): array;

    public function markSent(int $id): void;

    public function markFailed(int $id, string $errorClass, int $delaySeconds, bool $terminal): void;

    public function recoverStaleLocks(int $staleAfterSeconds = 300, int $maxAttempts = 3): int;

    public function prune(int $olderThanDays = 7): int;
}
