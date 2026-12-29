<?php

declare(strict_types=1);

namespace App\Watch;

final class WatchAvailabilityStatus
{
    public const PENDING = 'pending';
    public const CHECKING = 'checking';
    public const CONFIRMED = 'confirmed';
    public const POSSIBLE = 'possible';
    public const NOT_FOUND = 'not_found';
    public const BLOCKED = 'blocked';
    public const UNKNOWN = 'unknown';
    public const UNVERIFIED = 'unverified';

    /** @var array<string, int> */
    private const TTL_BY_STATUS = [
        self::CONFIRMED => 43200,
        self::POSSIBLE => 43200,
        self::NOT_FOUND => 21600,
        self::BLOCKED => 86400,
        self::UNKNOWN => 900,
    ];

    public static function ttlSeconds(string $status): int
    {
        return self::TTL_BY_STATUS[$status] ?? 900;
    }

    public static function isHighlighted(string $status): bool
    {
        return in_array($status, [self::CONFIRMED, self::POSSIBLE], true);
    }
}
