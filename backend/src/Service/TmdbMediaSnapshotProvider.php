<?php

declare(strict_types=1);

namespace App\Service;

use App\Exception\NotFoundException;

/**
 * Снимает минимальный снапшот медиа с серверного TMDB-ответа.
 *
 * Клиент не передаёт название и постер: иначе главную можно подделать.
 */
final class TmdbMediaSnapshotProvider implements MediaSnapshotProviderInterface
{
    public function __construct(
        private MovieService $movies,
        private TvService $tv,
    ) {
    }

    public function snapshot(string $mediaType, int $sourceId): array
    {
        $data = $mediaType === 'movie'
            ? $this->movies->getMovieDetails($sourceId)
            : $this->tv->getTvDetails($sourceId);

        $title = trim((string) ($data['title'] ?? $data['name'] ?? $data['original_title'] ?? $data['original_name'] ?? ''));
        if ($title === '') {
            throw new NotFoundException('Медиа не найдено');
        }

        $date = (string) ($data['release_date'] ?? $data['first_air_date'] ?? '');
        $year = preg_match('/\A(\d{4})/', $date, $matches) === 1 ? (int) $matches[1] : null;
        $poster = $data['poster_path'] ?? null;

        return [
            'title' => mb_substr($title, 0, 255),
            'year' => $year !== null && $year >= 1900 && $year <= 2100 ? $year : null,
            'poster_path' => is_string($poster) && str_starts_with($poster, '/') && strlen($poster) <= 255
                ? $poster
                : null,
        ];
    }
}
