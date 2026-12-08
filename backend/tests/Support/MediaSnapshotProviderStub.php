<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Service\MediaSnapshotProviderInterface;

final class MediaSnapshotProviderStub implements MediaSnapshotProviderInterface
{
    /** @var list<array{media_type: string, source_id: int}> */
    public array $calls = [];

    /** @return array{title: string, year: int|null, poster_path: string|null} */
    public function snapshot(string $mediaType, int $sourceId): array
    {
        $this->calls[] = ['media_type' => $mediaType, 'source_id' => $sourceId];

        return ['title' => 'Бойцовский клуб', 'year' => 1999, 'poster_path' => '/poster.jpg'];
    }
}
