<?php

declare(strict_types=1);

namespace App\Repository;

interface CommentRepositoryInterface
{
    /**
     * @return array{id: int, body: string, created_at: string, edited_at: ?string, author_name: string}
     */
    public function create(
        int $userId,
        string $mediaType,
        int $sourceId,
        string $body,
        string $bodyHash,
        string $mediaTitle,
        ?int $mediaYear,
        ?string $posterPath,
    ): array;

    /** @return array{id: int, user_id: int, body: string, created_at: string, edited_at: ?string}|null */
    public function findById(int $id): ?array;

    public function deleteOwned(int $id, int $userId): bool;

    public function duplicateExists(
        int $userId,
        string $mediaType,
        int $sourceId,
        string $bodyHash,
        int $windowSeconds,
    ): bool;

    /**
     * @return array{
     *     items: list<array{id: int, body: string, created_at: string, edited_at: ?string, author_name: string, is_own: bool}>,
     *     next_before: int|null
     * }
     */
    public function listByMedia(
        string $mediaType,
        int $sourceId,
        int $limit,
        ?int $before,
        ?int $viewerId,
    ): array;

    /**
     * @return list<array{
     *     id: int,
     *     body: string,
     *     created_at: string,
     *     media_type: string,
     *     source_id: int,
     *     media_title: string,
     *     media_year: int|null,
     *     poster_path: string|null,
     *     author_name: string
     * }>
     */
    public function latest(int $limit): array;

    public function countByMedia(string $mediaType, int $sourceId): int;
}
