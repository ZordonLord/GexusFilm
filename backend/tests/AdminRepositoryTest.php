<?php

declare(strict_types=1);

namespace App\Tests;

use App\Database;
use App\Repository\AdminRepository;
use PHPUnit\Framework\TestCase;
use Throwable;

final class AdminRepositoryTest extends TestCase
{
    private ?\PDO $pdo = null;
    private int $firstUserId = 0;
    private int $secondUserId = 0;
    private string $suffix = '';
    private string $cacheSearchKey = '';
    private string $cacheExpiredKey = '';

    protected function setUp(): void
    {
        parent::setUp();
        try {
            $this->pdo = Database::connect();
            $this->suffix = bin2hex(random_bytes(8));
            $this->cacheSearchKey = 'cache:search:integration-' . $this->suffix;
            $this->cacheExpiredKey = 'cache:search:integration-expired-' . $this->suffix;

            $insert = $this->pdo->prepare(
                'INSERT INTO users (email, password_hash, display_name, email_verified_at)
                 VALUES (:email, :hash, :name, NOW()) RETURNING id'
            );
            foreach (['admin', 'moderator'] as $index => $name) {
                $email = "admin-$name-{$this->suffix}@example.invalid";
                $insert->execute([
                    'email' => $email,
                    'hash' => password_hash('fixture-only', PASSWORD_ARGON2ID),
                    'name' => $name . '-' . $this->suffix,
                ]);
                $userId = (int) $insert->fetchColumn();
                if ($index === 0) {
                    $this->firstUserId = $userId;
                } else {
                    $this->secondUserId = $userId;
                }
            }
        } catch (Throwable) {
            self::markTestSkipped('PostgreSQL integration database is not available.');
        }
    }

    protected function tearDown(): void
    {
        if ($this->pdo !== null) {
            $this->pdo->prepare("DELETE FROM admin_audit_log WHERE action = 'integration.action'")->execute();
            $this->pdo->prepare('DELETE FROM api_cache WHERE cache_key IN (:search, :expired)')
                ->execute(['search' => $this->cacheSearchKey, 'expired' => $this->cacheExpiredKey]);
            if ($this->firstUserId > 0 && $this->secondUserId > 0) {
                $this->pdo->prepare('DELETE FROM users WHERE id IN (:first, :second)')
                    ->execute(['first' => $this->firstUserId, 'second' => $this->secondUserId]);
            }
        }
        parent::tearDown();
    }

    public function testRolesUsersAuditCommentsAndCachePurge(): void
    {
        assert($this->pdo !== null);
        $repository = new AdminRepository($this->pdo);

        $repository->setRole($this->firstUserId, 'admin', null);
        $repository->setRole($this->secondUserId, 'moderator', $this->firstUserId);
        self::assertSame('admin', $repository->findRole($this->firstUserId));
        self::assertSame('moderator', $repository->findRole($this->secondUserId));
        self::assertSame(1, $repository->countRole('admin'));

        $users = $repository->adminListUsers($this->suffix, 'moderator', 10, 0);
        self::assertCount(1, $users);
        self::assertSame($this->secondUserId, $users[0]['id']);
        self::assertSame('moderator', $users[0]['role']);
        self::assertSame(1, $repository->adminCountUsers($this->suffix, 'moderator'));
        self::assertCount(2, $repository->adminListUsers($this->suffix, null, 10, 0));

        $detail = $repository->adminFindUser($this->firstUserId);
        self::assertSame('admin', $detail['role'] ?? null);
        self::assertTrue($detail['email_verified'] ?? false);

        self::assertSame(1, $repository->incrementSessionVersion($this->firstUserId));

        $repository->recordAudit([
            'actor_user_id' => $this->firstUserId,
            'action' => 'integration.action',
            'entity_type' => 'user',
            'entity_id' => $this->secondUserId,
            'reason' => 'Проверка',
            'metadata' => ['from' => 'user', 'to' => 'moderator'],
            'ip_hash' => str_repeat('a', 64),
        ]);
        $audit = $repository->listAudit('integration.action', $this->firstUserId, 10, 0);
        self::assertCount(1, $audit);
        self::assertSame('user', $audit[0]['metadata']['from']);
        self::assertSame('moderator', $audit[0]['metadata']['to']);
        self::assertSame('Проверка', $audit[0]['reason']);
        self::assertSame(1, $repository->countAudit('integration.action', $this->firstUserId));

        $mediaId = random_int(900000, 999999);
        $insertComment = $this->pdo->prepare(
            "INSERT INTO comments (user_id, media_type, source_id, body, body_hash, media_title, media_year, poster_path)
             VALUES (:user_id, 'movie', :source_id, :body, :hash, :title, 2024, NULL)
             RETURNING id"
        );
        $insertComment->execute([
            'user_id' => $this->secondUserId,
            'source_id' => $mediaId,
            'body' => 'Комментарий ' . $this->suffix,
            'hash' => hash('sha256', 'integration-' . $this->suffix),
            'title' => 'Тестовый фильм ' . $this->suffix,
        ]);
        $commentId = (int) $insertComment->fetchColumn();

        $comments = $repository->adminListComments('all', $this->suffix, null, $mediaId, 10, 0);
        self::assertCount(1, $comments);
        self::assertSame($commentId, $comments[0]['id']);
        self::assertSame('published', $comments[0]['status']);
        self::assertStringContainsString('***', $comments[0]['author_email_masked']);
        self::assertSame(1, $repository->adminCountComments('all', $this->suffix, null, $mediaId));

        $updated = $repository->adminSetCommentStatus($commentId, 'hidden');
        self::assertSame('hidden', $updated['status'] ?? null);
        self::assertCount(1, $repository->adminListComments('hidden', $this->suffix, null, $mediaId, 10, 0));
        self::assertCount(0, $repository->adminListComments('published', $this->suffix, null, $mediaId, 10, 0));

        $insertCache = $this->pdo->prepare(
            "INSERT INTO api_cache (cache_key, response, expires_at)
             VALUES (:key, '{\"ok\":true}'::jsonb, NOW() + INTERVAL '1 hour')"
        );
        $insertCache->execute(['key' => $this->cacheSearchKey]);
        self::assertGreaterThanOrEqual(1, $repository->purgeCache('search'));
        self::assertSame(0, $repository->purgeCache('search'));

        $stats = $repository->cacheStats();
        self::assertArrayHasKey('total_rows', $stats);
        self::assertIsArray($stats['namespaces']);

        $overview = $repository->overviewStats();
        self::assertArrayHasKey('users_total', $overview);
        self::assertArrayHasKey('comments_total', $overview);
    }

    public function testPurgeExpiredCacheBatchesDeletesOnlyExpiredRows(): void
    {
        assert($this->pdo !== null);
        $repository = new AdminRepository($this->pdo);
        $suffix = bin2hex(random_bytes(8));
        $expiredKeys = ['cache:test:expired-a:' . $suffix, 'cache:test:expired-b:' . $suffix];
        $activeKey = 'cache:test:active:' . $suffix;

        $this->pdo->beginTransaction();
        try {
            $insertExpired = $this->pdo->prepare(
                "INSERT INTO api_cache (cache_key, response, expires_at)
                 VALUES (:key, '{\"ok\":true}'::jsonb, NOW() - INTERVAL '1 hour')"
            );
            foreach ($expiredKeys as $key) {
                $insertExpired->execute(['key' => $key]);
            }
            $this->pdo->prepare(
                "INSERT INTO api_cache (cache_key, response, expires_at)
                 VALUES (:key, '{\"ok\":true}'::jsonb, NOW() + INTERVAL '1 hour')"
            )->execute(['key' => $activeKey]);

            $deleted = $repository->purgeExpiredCacheBatches(1);
            self::assertGreaterThanOrEqual(2, $deleted);

            $exists = $this->pdo->prepare('SELECT 1 FROM api_cache WHERE cache_key = :key');
            foreach ([...$expiredKeys, $activeKey] as $index => $key) {
                $exists->execute(['key' => $key]);
                $found = $exists->fetchColumn() !== false;
                if ($index < count($expiredKeys)) {
                    self::assertFalse($found, 'Истёкшая запись должна быть удалена');
                } else {
                    self::assertTrue($found, 'Активная запись должна сохраниться');
                }
            }
        } finally {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $this->pdo->prepare(
                'DELETE FROM api_cache WHERE cache_key IN (:expired_a, :expired_b, :active)'
            )->execute([
                'expired_a' => $expiredKeys[0],
                'expired_b' => $expiredKeys[1],
                'active' => $activeKey,
            ]);
        }
    }

    public function testAdminListRejectsInvalidScopeAndEscapesSearchWildcards(): void
    {
        assert($this->pdo !== null);
        $repository = new AdminRepository($this->pdo);

        $users = $repository->adminListUsers('%', null, 10, 0);
        self::assertSame([], $users);

        $this->expectException(\InvalidArgumentException::class);
        $repository->purgeCache('all');
    }
}
