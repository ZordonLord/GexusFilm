<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Repository\UserMediaRepositoryInterface;

final class UserMediaRepositoryStub implements UserMediaRepositoryInterface
{
    /** @var list<array{user_id: int, list_type: string, media_type: string, source_id: int, list_status: string|null}> */
    public array $items = [];

    /** @var list<array{user_id: int, media_type: string, source_id: int}> */
    public array $visits = [];

    public array $history = [];

    public int $clearedUserId = 0;

    /** @var array<string, array{favorites: int, watching: int, watched: int, planned: int, dropped: int}> */
    public array $stats = [];

    /** @var array<int, array{media_type: string, source_id: int, rating: int}> */
    public array $ratings = [];

    /** @var list<array{user_id: int, media_type: string, source_id: int, season_number: int, episode_number: int}> */
    public array $episodes = [];

    public function getList(int $userId, string $listType): array
    {
        return array_values(array_map(
            static fn (array $item): array => [
                'media_type' => $item['media_type'],
                'source_id' => $item['source_id'],
                'list_status' => $item['list_status'],
                'added_at' => '2026-11-03T00:00:00+00:00',
            ],
            array_filter(
                $this->items,
                static fn (array $item): bool => $item['user_id'] === $userId
                    && $item['list_type'] === $listType,
            ),
        ));
    }

    public function contains(int $userId, string $listType, string $mediaType, int $sourceId): bool
    {
        foreach ($this->items as $item) {
            if (
                $item['user_id'] === $userId
                && $item['list_type'] === $listType
                && $item['media_type'] === $mediaType
                && $item['source_id'] === $sourceId
            ) {
                return true;
            }
        }

        return false;
    }

    public function countList(int $userId, string $listType): int
    {
        return count(array_filter(
            $this->items,
            static fn (array $item): bool => $item['user_id'] === $userId
                && $item['list_type'] === $listType,
        ));
    }

    public function getEntry(int $userId, string $listType, string $mediaType, int $sourceId): ?array
    {
        foreach ($this->items as $item) {
            if (
                $item['user_id'] === $userId
                && $item['list_type'] === $listType
                && $item['media_type'] === $mediaType
                && $item['source_id'] === $sourceId
            ) {
                return ['list_status' => $item['list_status']];
            }
        }

        return null;
    }

    public function add(int $userId, string $listType, string $mediaType, int $sourceId, ?string $listStatus = null): void
    {
        if (!$this->contains($userId, $listType, $mediaType, $sourceId)) {
            $this->items[] = [
                'user_id' => $userId,
                'list_type' => $listType,
                'media_type' => $mediaType,
                'source_id' => $sourceId,
                'list_status' => $listStatus,
            ];
        }
    }

    public function remove(int $userId, string $listType, string $mediaType, int $sourceId): void
    {
        $this->items = array_values(array_filter(
            $this->items,
            static fn (array $item): bool => !(
                $item['user_id'] === $userId
                && $item['list_type'] === $listType
                && $item['media_type'] === $mediaType
                && $item['source_id'] === $sourceId
            ),
        ));
    }

    public function setListStatus(
        int $userId,
        string $listType,
        string $mediaType,
        int $sourceId,
        ?string $listStatus,
    ): void {
        foreach ($this->items as $index => $item) {
            if (
                $item['user_id'] === $userId
                && $item['list_type'] === $listType
                && $item['media_type'] === $mediaType
                && $item['source_id'] === $sourceId
            ) {
                $this->items[$index]['list_status'] = $listStatus;
            }
        }
    }

    public function getMediaListStats(string $mediaType, int $sourceId): array
    {
        return $this->stats["{$mediaType}:{$sourceId}"] ?? [
            'favorites' => 0,
            'watching' => 0,
            'watched' => 0,
            'planned' => 0,
            'dropped' => 0,
        ];
    }

    public function getHistory(int $userId): array
    {
        return array_values(array_filter(
            $this->history,
            static fn (array $item): bool => $item['user_id'] === $userId,
        ));
    }

    public function recordVisit(int $userId, string $mediaType, int $sourceId): void
    {
        $this->visits[] = ['user_id' => $userId, 'media_type' => $mediaType, 'source_id' => $sourceId];
    }

    public function clearHistory(int $userId): void
    {
        $this->clearedUserId = $userId;
        $this->history = array_values(array_filter(
            $this->history,
            static fn (array $item): bool => $item['user_id'] !== $userId,
        ));
    }

    public function getRatingSummary(string $mediaType, int $sourceId): array
    {
        $ratings = array_values(array_filter(
            $this->ratings,
            static fn (array $item): bool => $item['media_type'] === $mediaType
                && $item['source_id'] === $sourceId,
        ));

        return [
            'average' => $ratings === []
                ? null
                : array_sum(array_column($ratings, 'rating')) / count($ratings),
            'count' => count($ratings),
        ];
    }

    public function getUserRating(int $userId, string $mediaType, int $sourceId): ?int
    {
        $entry = $this->ratings[$userId] ?? null;

        return $entry !== null
            && $entry['media_type'] === $mediaType
            && $entry['source_id'] === $sourceId
            ? $entry['rating']
            : null;
    }

    public function setRating(int $userId, string $mediaType, int $sourceId, int $rating): void
    {
        $this->ratings[$userId] = [
            'media_type' => $mediaType,
            'source_id' => $sourceId,
            'rating' => $rating,
        ];
    }

    public function deleteRating(int $userId, string $mediaType, int $sourceId): void
    {
        if ($this->getUserRating($userId, $mediaType, $sourceId) !== null) {
            unset($this->ratings[$userId]);
        }
    }

    public function getEpisodeProgress(int $userId, string $mediaType, int $sourceId): array
    {
        return array_values(array_map(
            static fn (array $item): array => [
                'season_number' => $item['season_number'],
                'episode_number' => $item['episode_number'],
                'watched_at' => '2026-12-12T00:00:00+00:00',
            ],
            array_filter(
                $this->episodes,
                static fn (array $item): bool => $item['user_id'] === $userId
                    && $item['media_type'] === $mediaType
                    && $item['source_id'] === $sourceId,
            ),
        ));
    }

    public function markEpisodeWatched(
        int $userId,
        string $mediaType,
        int $sourceId,
        int $seasonNumber,
        int $episodeNumber,
    ): void {
        foreach ($this->episodes as $item) {
            if (
                $item['user_id'] === $userId
                && $item['media_type'] === $mediaType
                && $item['source_id'] === $sourceId
                && $item['season_number'] === $seasonNumber
                && $item['episode_number'] === $episodeNumber
            ) {
                return;
            }
        }

        $this->episodes[] = [
            'user_id' => $userId,
            'media_type' => $mediaType,
            'source_id' => $sourceId,
            'season_number' => $seasonNumber,
            'episode_number' => $episodeNumber,
        ];
    }

    public function unmarkEpisodeWatched(
        int $userId,
        string $mediaType,
        int $sourceId,
        int $seasonNumber,
        int $episodeNumber,
    ): void {
        $this->episodes = array_values(array_filter(
            $this->episodes,
            static fn (array $item): bool => !(
                $item['user_id'] === $userId
                && $item['media_type'] === $mediaType
                && $item['source_id'] === $sourceId
                && $item['season_number'] === $seasonNumber
                && $item['episode_number'] === $episodeNumber
            ),
        ));
    }

    public function resetProgress(int $userId, string $mediaType, int $sourceId): int
    {
        $before = count($this->episodes);
        $this->episodes = array_values(array_filter(
            $this->episodes,
            static fn (array $item): bool => !(
                $item['user_id'] === $userId
                && $item['media_type'] === $mediaType
                && $item['source_id'] === $sourceId
            ),
        ));

        return $before - count($this->episodes);
    }
}
