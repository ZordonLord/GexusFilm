<?php

declare(strict_types=1);

namespace App\Tests;

use App\Database;
use App\Repository\CommentRepository;
use App\Repository\UserRepository;
use PHPUnit\Framework\TestCase;
use Throwable;

final class CommentRepositoryTest extends TestCase
{
    private ?\PDO $pdo = null;
    private int $firstUserId = 0;
    private int $secondUserId = 0;

    protected function setUp(): void
    {
        parent::setUp();
        try {
            $this->pdo = Database::connect();
            $suffix = bin2hex(random_bytes(8));
            $insert = $this->pdo->prepare(
                'INSERT INTO users (email, password_hash) VALUES (:email, :hash) RETURNING id'
            );
            foreach (["comments-a-$suffix@example.invalid", "comments-b-$suffix@example.invalid"] as $index => $email) {
                $insert->execute(['email' => $email, 'hash' => password_hash('fixture-only', PASSWORD_ARGON2ID)]);
                $userId = (int) $insert->fetchColumn();
                if ($index === 0) {
                    $this->firstUserId = $userId;
                } else {
                    $this->secondUserId = $userId;
                }
            }
        } catch (Throwable $exception) {
            self::markTestSkipped('PostgreSQL integration database is not available.');
        }
    }

    protected function tearDown(): void
    {
        if ($this->pdo !== null && $this->firstUserId > 0 && $this->secondUserId > 0) {
            $statement = $this->pdo->prepare('DELETE FROM users WHERE id = :first OR id = :second');
            $statement->execute([
                'first' => $this->firstUserId,
                'second' => $this->secondUserId,
            ]);
            $this->pdo->exec("DELETE FROM api_cache WHERE cache_key LIKE 'comments-latest:v1:%'");
        }
        parent::tearDown();
    }

    public function testCreateListPaginateAndDeleteOwnership(): void
    {
        $repository = new CommentRepository($this->pdo);
        $mediaId = random_int(900000, 999999);
        $first = $repository->create(
            $this->firstUserId,
            'movie',
            $mediaId,
            'Первый комментарий',
            hash('sha256', 'first'),
            'Тестовый фильм',
            2024,
            '/poster.jpg',
        );
        $repository->create(
            $this->firstUserId,
            'movie',
            $mediaId,
            'Второй комментарий',
            hash('sha256', 'second'),
            'Тестовый фильм',
            2024,
            null,
        );
        $third = $repository->create(
            $this->secondUserId,
            'movie',
            $mediaId,
            'Третий комментарий',
            hash('sha256', 'third'),
            'Тестовый фильм',
            2024,
            null,
        );

        self::assertSame(3, $repository->countByMedia('movie', $mediaId));

        $page = $repository->listByMedia('movie', $mediaId, 2, null, $this->firstUserId);
        self::assertCount(2, $page['items']);
        self::assertSame($third['id'], $page['items'][0]['id']);
        self::assertFalse($page['items'][0]['is_own']);
        self::assertNotNull($page['next_before']);

        $next = $repository->listByMedia('movie', $mediaId, 2, $page['next_before'], $this->firstUserId);
        self::assertCount(1, $next['items']);
        self::assertTrue($next['items'][0]['is_own']);
        self::assertNull($next['next_before']);

        self::assertFalse($repository->deleteOwned($first['id'], $this->secondUserId));
        self::assertTrue($repository->deleteOwned($first['id'], $this->firstUserId));
        self::assertFalse($repository->deleteOwned($first['id'], $this->firstUserId));
        self::assertSame(2, $repository->countByMedia('movie', $mediaId));
    }

    public function testDuplicateWindowDetectsRepeatedBody(): void
    {
        $repository = new CommentRepository($this->pdo);
        $mediaId = random_int(900000, 999999);
        $hash = hash('sha256', 'same-body');

        $repository->create($this->firstUserId, 'movie', $mediaId, 'Одинаковый текст', $hash, 'Фильм', null, null);

        self::assertTrue($repository->duplicateExists($this->firstUserId, 'movie', $mediaId, $hash, 600));
        self::assertFalse($repository->duplicateExists($this->secondUserId, 'movie', $mediaId, $hash, 600));
        self::assertFalse($repository->duplicateExists($this->firstUserId, 'tv', $mediaId, $hash, 600));
        self::assertFalse($repository->duplicateExists($this->firstUserId, 'movie', $mediaId, hash('sha256', 'other'), 600));
    }

    public function testLatestCacheAndCascadeDeletion(): void
    {
        $repository = new CommentRepository($this->pdo);
        $mediaId = random_int(900000, 999999);
        $comment = $repository->create(
            $this->firstUserId,
            'tv',
            $mediaId,
            'Комментарий для главной',
            hash('sha256', 'latest'),
            'Тестовый сериал',
            2023,
            '/tv-poster.jpg',
        );

        $latest = $repository->latest(10);
        self::assertContains($comment['id'], array_column($latest, 'id'));
        $cached = $repository->latest(10);
        self::assertSame(array_column($latest, 'id'), array_column($cached, 'id'));
        self::assertSame($latest[0]['body'], $cached[0]['body']);

        (new UserRepository($this->pdo))->deleteById($this->firstUserId);

        self::assertNotContains($comment['id'], array_column($repository->latest(10), 'id'));
        self::assertSame(0, $repository->countByMedia('tv', $mediaId));
    }
}
