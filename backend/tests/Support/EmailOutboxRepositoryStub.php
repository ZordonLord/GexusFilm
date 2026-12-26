<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Repository\EmailOutboxRepositoryInterface;

final class EmailOutboxRepositoryStub implements EmailOutboxRepositoryInterface
{
    /** @var list<array{kind: string, recipient: string, code: ?string}> */
    public array $enqueued = [];

    /** @var list<array{id: int, kind: string, recipient: string, code: ?string, attempts: int}> */
    public array $entries = [];

    /** @var list<int> */
    public array $sentIds = [];

    /** @var list<array{id: int, error: string, delay: int, terminal: bool}> */
    public array $failed = [];

    public int $recoverCalls = 0;
    public int $pruneCalls = 0;
    public int $recoverResult = 0;
    public int $pruneResult = 0;

    public function enqueue(string $kind, string $recipient, ?string $code = null): void
    {
        $this->enqueued[] = [
            'kind' => $kind,
            'recipient' => $recipient,
            'code' => $code,
        ];
    }

    public function claimDue(int $limit = 20): array
    {
        $claimed = $this->entries;
        $this->entries = [];

        return array_slice($claimed, 0, $limit);
    }

    public function markSent(int $id): void
    {
        $this->sentIds[] = $id;
    }

    public function markFailed(int $id, string $errorClass, int $delaySeconds, bool $terminal): void
    {
        $this->failed[] = [
            'id' => $id,
            'error' => $errorClass,
            'delay' => $delaySeconds,
            'terminal' => $terminal,
        ];
    }

    public function recoverStaleLocks(int $staleAfterSeconds = 300, int $maxAttempts = 3): int
    {
        $this->recoverCalls++;

        return $this->recoverResult;
    }

    public function prune(int $olderThanDays = 7): int
    {
        $this->pruneCalls++;

        return $this->pruneResult;
    }
}
