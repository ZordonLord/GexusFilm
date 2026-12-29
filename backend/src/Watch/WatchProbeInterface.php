<?php

declare(strict_types=1);

namespace App\Watch;

interface WatchProbeInterface
{
    /**
     * @param array<string, mixed> $provider
     * @param array<string, mixed> $media
     * @return array{status: string, found_url: ?string, matched_title: ?string, confidence: int, error: ?string}
     */
    public function probe(array $provider, array $media): array;
}
