<?php

declare(strict_types=1);

namespace App\Repository;

interface UserMediaRepositoryInterface
{
    /** @return list<array{media_type: string, source_id: int, added_at: string, list_status: string|null, media: array<string, mixed>|null}> */
    public function getList(int $userId, string $listType): array;

    public function contains(int $userId, string $listType, string $mediaType, int $sourceId): bool;

    /** Количество элементов в списке пользователя. */
    public function countList(int $userId, string $listType): int;

    /**
     * Элемент списка с его статусом-закладкой.
     *
     * @return array{list_status: string|null}|null null — элемента нет в списке
     */
    public function getEntry(int $userId, string $listType, string $mediaType, int $sourceId): ?array;

    public function add(int $userId, string $listType, string $mediaType, int $sourceId, ?string $listStatus = null): void;

    public function remove(int $userId, string $listType, string $mediaType, int $sourceId): void;

    /** Назначает список-закладку элементу списка watch_later. */
    public function setListStatus(
        int $userId,
        string $listType,
        string $mediaType,
        int $sourceId,
        ?string $listStatus,
    ): void;

    /**
     * Публичная агрегированная статистика по медиа: сколько людей в избранном
     * и распределение по спискам-закладкам.
     *
     * @return array{favorites: int, watching: int, watched: int, planned: int, dropped: int}
     */
    public function getMediaListStats(string $mediaType, int $sourceId): array;

    /** @return list<array{media_type: string, source_id: int, last_viewed_at: string, media: array<string, mixed>|null}> */
    public function getHistory(int $userId): array;

    public function recordVisit(int $userId, string $mediaType, int $sourceId): void;

    public function clearHistory(int $userId): void;

    /** @return array{average: float|null, count: int} */
    public function getRatingSummary(string $mediaType, int $sourceId): array;

    public function getUserRating(int $userId, string $mediaType, int $sourceId): ?int;

    public function setRating(int $userId, string $mediaType, int $sourceId, int $rating): void;

    public function deleteRating(int $userId, string $mediaType, int $sourceId): void;

    /** @return list<array{season_number: int, episode_number: int, watched_at: string}> */
    public function getEpisodeProgress(int $userId, string $mediaType, int $sourceId): array;

    public function markEpisodeWatched(
        int $userId,
        string $mediaType,
        int $sourceId,
        int $seasonNumber,
        int $episodeNumber,
    ): void;

    public function unmarkEpisodeWatched(
        int $userId,
        string $mediaType,
        int $sourceId,
        int $seasonNumber,
        int $episodeNumber,
    ): void;

    public function resetProgress(int $userId, string $mediaType, int $sourceId): int;
}
