<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Repository\CommentRepositoryInterface;

final class CommentRepositoryStub implements CommentRepositoryInterface
{
    /** @var list<array<string, mixed>> */
    public array $comments = [];

    /** @var list<array<string, mixed>> */
    public array $latestItems = [];

    public bool $duplicate = false;

    public int $latestLimit = 0;

    private int $nextId = 1;

    /** @return array{id: int, body: string, created_at: string, edited_at: ?string, author_name: string} */
    public function create(
        int $userId,
        string $mediaType,
        int $sourceId,
        string $body,
        string $bodyHash,
        string $mediaTitle,
        ?int $mediaYear,
        ?string $posterPath,
    ): array {
        $comment = [
            'id' => $this->nextId++,
            'user_id' => $userId,
            'media_type' => $mediaType,
            'source_id' => $sourceId,
            'body' => $body,
            'body_hash' => $bodyHash,
            'media_title' => $mediaTitle,
            'media_year' => $mediaYear,
            'poster_path' => $posterPath,
            'created_at' => '2026-12-08T12:00:00+00:00',
            'edited_at' => null,
            'author_name' => 'Тестовый пользователь',
        ];
        $this->comments[] = $comment;

        return [
            'id' => $comment['id'],
            'body' => $comment['body'],
            'created_at' => $comment['created_at'],
            'edited_at' => null,
            'author_name' => $comment['author_name'],
        ];
    }

    public function findById(int $id): ?array
    {
        foreach ($this->comments as $comment) {
            if ($comment['id'] === $id) {
                return $comment;
            }
        }

        return null;
    }

    public function deleteOwned(int $id, int $userId): bool
    {
        foreach ($this->comments as $index => $comment) {
            if ($comment['id'] === $id && $comment['user_id'] === $userId) {
                array_splice($this->comments, $index, 1);

                return true;
            }
        }

        return false;
    }

    public function duplicateExists(
        int $userId,
        string $mediaType,
        int $sourceId,
        string $bodyHash,
        int $windowSeconds,
    ): bool {
        return $this->duplicate;
    }

    public function listByMedia(
        string $mediaType,
        int $sourceId,
        int $limit,
        ?int $before,
        ?int $viewerId,
    ): array {
        $items = array_values(array_filter($this->comments, static fn (array $comment): bool =>
            $comment['media_type'] === $mediaType
            && $comment['source_id'] === $sourceId
            && ($before === null || $comment['id'] < $before)));

        $items = array_slice(array_reverse($items), 0, $limit);

        return [
            'items' => array_map(static fn (array $comment): array => [
                'id' => $comment['id'],
                'body' => $comment['body'],
                'created_at' => $comment['created_at'],
                'edited_at' => $comment['edited_at'],
                'author_name' => $comment['author_name'],
                'is_own' => $viewerId !== null && $comment['user_id'] === $viewerId,
            ], $items),
            'next_before' => count($items) === $limit ? $items[count($items) - 1]['id'] ?? null : null,
        ];
    }

    public function latest(int $limit): array
    {
        $this->latestLimit = $limit;

        return array_slice($this->latestItems, 0, $limit);
    }

    public function countByMedia(string $mediaType, int $sourceId): int
    {
        return count(array_filter($this->comments, static fn (array $comment): bool =>
            $comment['media_type'] === $mediaType && $comment['source_id'] === $sourceId));
    }
}
