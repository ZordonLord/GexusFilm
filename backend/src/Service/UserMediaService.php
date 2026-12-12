<?php

declare(strict_types=1);

namespace App\Service;

use App\Exception\NotFoundException;
use App\Exception\ValidationException;
use App\Repository\UserMediaRepositoryInterface;

final class UserMediaService
{
    /** Допустимые списки статуса избранного: Смотрю, Просмотрено, В планах, Брошено. */
    public const FAVORITE_LIST_STATUSES = ['watching', 'watched', 'planned', 'dropped'];

    public function __construct(private UserMediaRepositoryInterface $media)
    {
    }

    /** @return list<array{media_type: string, source_id: int, added_at: string, list_status: string|null}> */
    public function getFavorites(int $userId): array
    {
        return $this->media->getList($userId, 'favorites');
    }

    /** Количество элементов в избранном пользователя. */
    public function countFavorites(int $userId): int
    {
        return $this->media->countList($userId, 'favorites');
    }

    /** @return list<array{media_type: string, source_id: int, last_viewed_at: string}> */
    public function getHistory(int $userId): array
    {
        return $this->media->getHistory($userId);
    }

    /** @return array{is_favorite: bool, list_status: string|null} */
    public function getFavoriteStatus(int $userId, string $mediaType, int $sourceId): array
    {
        $this->validateMediaIdentity($mediaType, $sourceId);

        $entry = $this->media->getFavoriteEntry($userId, $mediaType, $sourceId);

        return [
            'is_favorite' => $entry !== null,
            'list_status' => $entry['list_status'] ?? null,
        ];
    }

    public function isFavorite(int $userId, string $mediaType, int $sourceId): bool
    {
        return $this->getFavoriteStatus($userId, $mediaType, $sourceId)['is_favorite'];
    }

    public function recordVisit(int $userId, string $mediaType, int $sourceId): void
    {
        $this->validateMediaIdentity($mediaType, $sourceId);

        $this->media->recordVisit($userId, $mediaType, $sourceId);
    }

    public function addFavorite(int $userId, string $mediaType, int $sourceId, ?string $listStatus = null): void
    {
        $this->validateMediaIdentity($mediaType, $sourceId);
        $this->validateListStatus($listStatus);
        $this->media->add($userId, 'favorites', $mediaType, $sourceId, $listStatus);
    }

    public function removeFavorite(int $userId, string $mediaType, int $sourceId): void
    {
        $this->validateMediaIdentity($mediaType, $sourceId);
        $this->media->remove($userId, 'favorites', $mediaType, $sourceId);
    }

    /** Меняет список статуса у элемента, который уже есть в избранном. */
    public function setFavoriteListStatus(int $userId, string $mediaType, int $sourceId, ?string $listStatus): void
    {
        $this->validateMediaIdentity($mediaType, $sourceId);
        $this->validateListStatus($listStatus);

        if ($this->media->getFavoriteEntry($userId, $mediaType, $sourceId) === null) {
            throw new NotFoundException('Элемент не найден в избранном');
        }

        $this->media->setListStatus($userId, $mediaType, $sourceId, $listStatus);
    }

    /** Публичная статистика «в списках у людей» без персональных данных. */
    public function getMediaListStats(string $mediaType, int $sourceId): array
    {
        $this->validateMediaIdentity($mediaType, $sourceId);

        return $this->media->getMediaListStats($mediaType, $sourceId);
    }

    public function clearHistory(int $userId): void
    {
        $this->media->clearHistory($userId);
    }

    /** @return list<array{media_type: string, source_id: int, added_at: string}> */
    public function getWatchLater(int $userId): array
    {
        return array_map(
            static fn (array $item): array => [
                'media_type' => $item['media_type'],
                'source_id' => $item['source_id'],
                'added_at' => $item['added_at'],
            ],
            $this->media->getList($userId, 'watch_later'),
        );
    }

    public function countWatchLater(int $userId): int
    {
        return $this->media->countList($userId, 'watch_later');
    }

    public function isInWatchLater(int $userId, string $mediaType, int $sourceId): bool
    {
        $this->validateMediaIdentity($mediaType, $sourceId);

        return $this->media->contains($userId, 'watch_later', $mediaType, $sourceId);
    }

    public function addToWatchLater(int $userId, string $mediaType, int $sourceId): void
    {
        $this->validateMediaIdentity($mediaType, $sourceId);
        $this->media->add($userId, 'watch_later', $mediaType, $sourceId);
    }

    public function removeFromWatchLater(int $userId, string $mediaType, int $sourceId): void
    {
        $this->validateMediaIdentity($mediaType, $sourceId);
        $this->media->remove($userId, 'watch_later', $mediaType, $sourceId);
    }

    /**
     * Средняя оценка и количество голосов. Персональная оценка возвращается
     * только при наличии авторизованного пользователя.
     *
     * @return array{average: float|null, count: int, my_rating: int|null}
     */
    public function getRatingSummary(?int $userId, string $mediaType, int $sourceId): array
    {
        $this->validateMediaIdentity($mediaType, $sourceId);
        $summary = $this->media->getRatingSummary($mediaType, $sourceId);

        return [
            'average' => $summary['average'] === null ? null : round($summary['average'], 1),
            'count' => $summary['count'],
            'my_rating' => $userId === null ? null : $this->media->getUserRating($userId, $mediaType, $sourceId),
        ];
    }

    /** Создаёт или изменяет единственную оценку пользователя (1–5 звёзд). */
    public function rateMedia(int $userId, string $mediaType, int $sourceId, int $rating): array
    {
        $this->validateMediaIdentity($mediaType, $sourceId);
        if ($rating < 1 || $rating > 5) {
            throw new ValidationException('Оценка должна быть целым числом от 1 до 5');
        }

        $this->media->setRating($userId, $mediaType, $sourceId, $rating);

        return $this->getRatingSummary($userId, $mediaType, $sourceId);
    }

    public function removeRating(int $userId, string $mediaType, int $sourceId): array
    {
        $this->validateMediaIdentity($mediaType, $sourceId);
        $this->media->deleteRating($userId, $mediaType, $sourceId);

        return $this->getRatingSummary($userId, $mediaType, $sourceId);
    }

    /**
     * Прогресс эпизодов сериала: список отмеченных эпизодов и агрегаты по сезонам.
     * Клиент сопоставляет watched_count с episode_count из TMDB.
     *
     * @return array{
     *     results: list<array{season_number: int, episode_number: int, watched_at: string}>,
     *     seasons: list<array{season_number: int, watched_count: int}>,
     *     total_watched: int
     * }
     */
    public function getProgress(int $userId, string $mediaType, int $sourceId): array
    {
        $this->validateProgressIdentity($mediaType, $sourceId);
        $results = $this->media->getEpisodeProgress($userId, $mediaType, $sourceId);
        $seasons = [];

        foreach ($results as $episode) {
            $seasonNumber = $episode['season_number'];
            $seasons[$seasonNumber] = ($seasons[$seasonNumber] ?? 0) + 1;
        }

        return [
            'results' => $results,
            'seasons' => array_map(
                static fn (int $seasonNumber, int $watchedCount): array => [
                    'season_number' => $seasonNumber,
                    'watched_count' => $watchedCount,
                ],
                array_keys($seasons),
                array_values($seasons),
            ),
            'total_watched' => count($results),
        ];
    }

    public function markEpisodeWatched(
        int $userId,
        string $mediaType,
        int $sourceId,
        int $seasonNumber,
        int $episodeNumber,
    ): void {
        $this->validateProgressIdentity($mediaType, $sourceId);
        $this->validateEpisode($seasonNumber, $episodeNumber);
        $this->media->markEpisodeWatched($userId, $mediaType, $sourceId, $seasonNumber, $episodeNumber);
    }

    public function unmarkEpisodeWatched(
        int $userId,
        string $mediaType,
        int $sourceId,
        int $seasonNumber,
        int $episodeNumber,
    ): void {
        $this->validateProgressIdentity($mediaType, $sourceId);
        $this->validateEpisode($seasonNumber, $episodeNumber);
        $this->media->unmarkEpisodeWatched($userId, $mediaType, $sourceId, $seasonNumber, $episodeNumber);
    }

    public function resetProgress(int $userId, string $mediaType, int $sourceId): int
    {
        $this->validateProgressIdentity($mediaType, $sourceId);

        return $this->media->resetProgress($userId, $mediaType, $sourceId);
    }

    private function validateMediaIdentity(string $mediaType, int $sourceId): void
    {
        if (!in_array($mediaType, ['movie', 'tv'], true) || $sourceId < 1) {
            throw new ValidationException('Указан некорректный тип или идентификатор контента');
        }
    }

    /** Прогресс эпизодов существует только для сериалов. */
    private function validateProgressIdentity(string $mediaType, int $sourceId): void
    {
        $this->validateMediaIdentity($mediaType, $sourceId);
        if ($mediaType !== 'tv') {
            throw new ValidationException('Прогресс эпизодов доступен только для сериалов');
        }
    }

    private function validateEpisode(int $seasonNumber, int $episodeNumber): void
    {
        if ($seasonNumber < 0 || $episodeNumber < 1) {
            throw new ValidationException('Указан некорректный номер сезона или эпизода');
        }
    }

    private function validateListStatus(?string $listStatus): void
    {
        if ($listStatus !== null && !in_array($listStatus, self::FAVORITE_LIST_STATUSES, true)) {
            throw new ValidationException('Указан неизвестный список');
        }
    }
}
