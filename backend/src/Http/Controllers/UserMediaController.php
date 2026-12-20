<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\AuthSession;
use App\Service\UserMediaService;

final class UserMediaController
{
    public function __construct(
        private UserMediaService $media,
        private AuthSession $session,
    ) {
    }

    public function getFavorites(): array
    {
        return ['results' => $this->media->getFavorites($this->session->requireUserId())];
    }

    public function getFavoritesCount(): array
    {
        return ['favorites' => $this->media->countFavorites($this->session->requireUserId())];
    }

    public function getHistory(): array
    {
        return ['results' => $this->media->getHistory($this->session->requireUserId())];
    }

    public function getFavoriteStatus(string $mediaType, int $sourceId): array
    {
        return $this->media->getFavoriteStatus($this->session->requireUserId(), $mediaType, $sourceId);
    }

    public function addFavorite(string $csrfToken, string $mediaType, int $sourceId): array
    {
        $this->session->verifyCsrf($csrfToken);
        $this->media->addFavorite($this->session->requireUserId(), $mediaType, $sourceId);

        return ['is_favorite' => true];
    }

    public function removeFavorite(string $csrfToken, string $mediaType, int $sourceId): array
    {
        $this->session->verifyCsrf($csrfToken);
        $this->media->removeFavorite($this->session->requireUserId(), $mediaType, $sourceId);

        return ['is_favorite' => false];
    }

    public function getMediaListStats(string $mediaType, int $sourceId): array
    {
        return $this->media->getMediaListStats($mediaType, $sourceId);
    }

    public function recordVisit(string $csrfToken, string $mediaType, int $sourceId): array
    {
        $this->session->verifyCsrf($csrfToken);
        $this->media->recordVisit($this->session->requireUserId(), $mediaType, $sourceId);

        return ['recorded' => true];
    }

    public function clearHistory(string $csrfToken): array
    {
        $this->session->verifyCsrf($csrfToken);
        $this->media->clearHistory($this->session->requireUserId());

        return ['cleared' => true];
    }

    public function getWatchLater(): array
    {
        return ['results' => $this->media->getWatchLater($this->session->requireUserId())];
    }

    public function getWatchLaterCount(): array
    {
        return ['watch_later' => $this->media->countWatchLater($this->session->requireUserId())];
    }

    public function getWatchLaterStatus(string $mediaType, int $sourceId): array
    {
        return $this->media->getWatchLaterStatus(
            $this->session->requireUserId(),
            $mediaType,
            $sourceId,
        );
    }

    public function addToWatchLater(
        string $csrfToken,
        string $mediaType,
        int $sourceId,
        ?string $listStatus = null,
    ): array {
        $this->session->verifyCsrf($csrfToken);

        return $this->media->addToWatchLater(
            $this->session->requireUserId(),
            $mediaType,
            $sourceId,
            $listStatus,
        );
    }

    public function setWatchLaterStatus(
        string $csrfToken,
        string $mediaType,
        int $sourceId,
        ?string $listStatus,
    ): array {
        $this->session->verifyCsrf($csrfToken);

        return $this->media->setWatchLaterStatus(
            $this->session->requireUserId(),
            $mediaType,
            $sourceId,
            $listStatus,
        );
    }

    public function removeFromWatchLater(string $csrfToken, string $mediaType, int $sourceId): array
    {
        $this->session->verifyCsrf($csrfToken);
        $this->media->removeFromWatchLater($this->session->requireUserId(), $mediaType, $sourceId);

        return ['in_watch_later' => false];
    }

    /** Публичная средняя оценка; my_rating — только для активной сессии. */
    public function getRatings(string $mediaType, int $sourceId): array
    {
        $viewerId = $this->session->isAuthenticated() ? $this->session->requireUserId() : null;

        return $this->media->getRatingSummary($viewerId, $mediaType, $sourceId);
    }

    public function rateMedia(string $csrfToken, string $mediaType, int $sourceId, mixed $rating): array
    {
        $this->session->verifyCsrf($csrfToken);
        if (!is_int($rating) && !(is_string($rating) && ctype_digit($rating))) {
            throw new \App\Exception\ValidationException('Оценка должна быть целым числом от 1 до 5');
        }

        return $this->media->rateMedia(
            $this->session->requireUserId(),
            $mediaType,
            $sourceId,
            (int) $rating,
        );
    }

    public function removeRating(string $csrfToken, string $mediaType, int $sourceId): array
    {
        $this->session->verifyCsrf($csrfToken);

        return $this->media->removeRating($this->session->requireUserId(), $mediaType, $sourceId);
    }

    public function getProgress(string $mediaType, int $sourceId): array
    {
        return $this->media->getProgress($this->session->requireUserId(), $mediaType, $sourceId);
    }

    public function markEpisode(
        string $csrfToken,
        string $mediaType,
        int $sourceId,
        int $seasonNumber,
        int $episodeNumber,
    ): array {
        $this->session->verifyCsrf($csrfToken);
        $this->media->markEpisodeWatched(
            $this->session->requireUserId(),
            $mediaType,
            $sourceId,
            $seasonNumber,
            $episodeNumber,
        );

        return ['watched' => true];
    }

    public function unmarkEpisode(
        string $csrfToken,
        string $mediaType,
        int $sourceId,
        int $seasonNumber,
        int $episodeNumber,
    ): array {
        $this->session->verifyCsrf($csrfToken);
        $this->media->unmarkEpisodeWatched(
            $this->session->requireUserId(),
            $mediaType,
            $sourceId,
            $seasonNumber,
            $episodeNumber,
        );

        return ['watched' => false];
    }

    public function resetProgress(string $csrfToken, string $mediaType, int $sourceId): array
    {
        $this->session->verifyCsrf($csrfToken);
        $removed = $this->media->resetProgress(
            $this->session->requireUserId(),
            $mediaType,
            $sourceId,
        );

        return ['reset' => true, 'removed' => $removed];
    }
}
