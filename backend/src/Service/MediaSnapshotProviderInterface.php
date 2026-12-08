<?php

declare(strict_types=1);

namespace App\Service;

interface MediaSnapshotProviderInterface
{
    /** @return array{title: string, year: int|null, poster_path: string|null} */
    public function snapshot(string $mediaType, int $sourceId): array;
}
