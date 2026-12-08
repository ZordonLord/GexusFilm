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

    private function validateMediaIdentity(string $mediaType, int $sourceId): void
    {
        if (!in_array($mediaType, ['movie', 'tv'], true) || $sourceId < 1) {
            throw new ValidationException('Указан некорректный тип или идентификатор контента');
        }
    }

    private function validateListStatus(?string $listStatus): void
    {
        if ($listStatus !== null && !in_array($listStatus, self::FAVORITE_LIST_STATUSES, true)) {
            throw new ValidationException('Указан неизвестный список');
        }
    }
}
