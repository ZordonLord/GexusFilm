<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Service\RateLimitCheckerInterface;
use App\Service\RateLimitResult;

final class RateLimitCheckerStub implements RateLimitCheckerInterface
{
    /** @var list<array{client_id: string, bucket: string, limit: int, window: int}> */
    public array $checks = [];

    public function __construct(private bool $allowed = true)
    {
    }

    public function deny(): void
    {
        $this->allowed = false;
    }

    public function check(string $clientId, string $bucket, int $limit, int $windowSeconds): RateLimitResult
    {
        $this->checks[] = [
            'client_id' => $clientId,
            'bucket' => $bucket,
            'limit' => $limit,
            'window' => $windowSeconds,
        ];

        return new RateLimitResult(
            $this->allowed,
            $limit,
            $this->allowed ? max(0, $limit - 1) : 0,
            time() + $windowSeconds,
            $this->allowed ? null : 42,
        );
    }
}
