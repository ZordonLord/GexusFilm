<?php

declare(strict_types=1);

namespace App\Tests;

use App\Exception\ConflictException;
use App\Exception\ValidationException;
use App\Service\AdminAuditService;
use App\Service\AdminService;
use App\Tests\Support\AdminRepositoryStub;
use App\Tests\Support\UserRepositoryStub;
use PHPUnit\Framework\TestCase;

final class AdminServiceTest extends TestCase
{
    /** @return array{service: AdminService, repo: AdminRepositoryStub, users: UserRepositoryStub} */
    private function makeService(): array
    {
        $repo = new AdminRepositoryStub();
        $users = new UserRepositoryStub();
        $users->storedUser = [
            'id' => 1,
            'email' => 'admin@example.com',
            'password_hash' => 'hash',
            'display_name' => 'Admin',
            'email_verified_at' => '2026-01-01 00:00:00+00',
            'session_version' => 0,
        ];
        $repo->users = [
            1 => [
                'id' => 1,
                'email' => 'admin@example.com',
                'display_name' => 'Admin',
                'email_verified' => true,
                'email_verified_at' => '2026-01-01 00:00:00+00',
                'created_at' => '2026-01-01 00:00:00+00',
                'session_version' => 0,
                'role' => 'admin',
                'comments_count' => 0,
                'favorites_count' => 0,
                'ratings_count' => 0,
            ],
            2 => [
                'id' => 2,
                'email' => 'person@example.com',
                'display_name' => 'Person',
                'email_verified' => true,
                'email_verified_at' => '2026-01-01 00:00:00+00',
                'created_at' => '2026-01-02 00:00:00+00',
                'session_version' => 0,
                'role' => 'user',
                'comments_count' => 0,
                'favorites_count' => 0,
                'ratings_count' => 0,
            ],
            3 => [
                'id' => 3,
                'email' => 'unverified@example.com',
                'display_name' => null,
                'email_verified' => false,
                'email_verified_at' => null,
                'created_at' => '2026-01-03 00:00:00+00',
                'session_version' => 0,
                'role' => 'user',
                'comments_count' => 0,
                'favorites_count' => 0,
                'ratings_count' => 0,
            ],
        ];
        $repo->roles = [1 => 'admin'];

        return [
            'service' => new AdminService($repo, $users, new AdminAuditService($repo)),
            'repo' => $repo,
            'users' => $users,
        ];
    }

    public function testListUsersMasksEmailsAndDetailRevealsThem(): void
    {
        ['service' => $service] = $this->makeService();

        $list = $service->listUsers('', null, 1, 25);
        $admin = $list['items'][0];
        self::assertSame('a****@example.com', $admin['email']);
        self::assertSame('a****@example.com', $admin['email_masked']);

        $detail = $service->getUser(1);
        self::assertSame('admin@example.com', $detail['email']);
        self::assertSame('a****@example.com', $detail['email_masked']);
    }

    public function testRoleChangeProtectsSelfLastAdminAndUnverifiedUsers(): void
    {
        ['service' => $service, 'repo' => $repo] = $this->makeService();

        try {
            $service->setUserRole(1, 1, 'moderator', null);
            self::fail('Expected self role change to be rejected.');
        } catch (ConflictException) {
            self::assertSame('admin', $repo->roles[1]);
        }

        try {
            $service->setUserRole(1, 3, 'moderator', null);
            self::fail('Expected unverified user to be rejected.');
        } catch (ValidationException) {
            self::assertArrayNotHasKey(3, $repo->roles);
        }

        $updated = $service->setUserRole(1, 2, 'moderator', 'Помогает с модерацией');
        self::assertSame('moderator', $updated['role']);
        self::assertSame('moderator', $repo->roles[2]);
        self::assertSame('user.role_changed', $repo->auditEntries[0]['action']);
        self::assertSame(['from' => 'user', 'to' => 'moderator'], $repo->auditEntries[0]['metadata']);

        $repo->roles[1] = 'admin';
        try {
            $service->setUserRole(2, 1, 'user', null);
            self::fail('Expected last admin demotion to be rejected.');
        } catch (ConflictException) {
            self::assertSame('admin', $repo->roles[1]);
        }
    }

    public function testRevokeSessionsAndDeleteUserAreAudited(): void
    {
        ['service' => $service, 'repo' => $repo, 'users' => $users] = $this->makeService();

        $result = $service->revokeUserSessions(1, 2, 'Подозрительная активность');
        self::assertSame(1, $result['session_version']);
        self::assertSame('user.sessions_revoked', $repo->auditEntries[0]['action']);

        try {
            $service->deleteUser(1, 1, 'self');
            self::fail('Expected self deletion to be rejected.');
        } catch (ConflictException) {
            self::assertNotNull($users->storedUser);
        }

        $service->deleteUser(1, 2, 'Удаление по запросу');
        self::assertSame('user.deleted', $repo->auditEntries[1]['action']);
        self::assertSame('p*****@example.com', $repo->auditEntries[1]['metadata']['email_masked']);
    }

    public function testDeletingLastAdminIsRejected(): void
    {
        ['service' => $service] = $this->makeService();

        $this->expectException(ConflictException::class);
        $service->deleteUser(2, 1, null);
    }

    public function testPurgeCacheValidatesAllowlistAndLogsReason(): void
    {
        ['service' => $service, 'repo' => $repo] = $this->makeService();

        try {
            $service->purgeCache(1, 'all', null);
            self::fail('Expected arbitrary scope to be rejected.');
        } catch (ValidationException) {
            self::assertNull($repo->lastPurgeScope);
        }

        $result = $service->purgeCache(1, 'comments-latest', 'Главная');
        self::assertSame('comments-latest', $result['scope']);
        self::assertSame(2, $result['deleted']);
        self::assertSame('cache.purged', $repo->auditEntries[0]['action']);
        self::assertSame('Главная', $repo->auditEntries[0]['reason']);
    }

    public function testAuditMetadataRedactsSensitiveKeys(): void
    {
        ['service' => $service, 'repo' => $repo] = $this->makeService();
        $audit = new AdminAuditService($repo);
        $_SERVER['REMOTE_ADDR'] = '203.0.113.10';

        $audit->log(1, 'test.action', 'user', 2, str_repeat('x', 600), [
            'password' => 'secret',
            'nested' => ['token' => 'abc', 'status' => 'ok'],
        ]);

        $entry = $repo->auditEntries[0];
        self::assertArrayNotHasKey('password', $entry['metadata']);
        self::assertArrayNotHasKey('token', $entry['metadata']['nested']);
        self::assertSame('ok', $entry['metadata']['nested']['status']);
        self::assertSame(500, mb_strlen($entry['reason']));
        self::assertNotSame('203.0.113.10', $entry['ip_hash']);
        self::assertSame(64, strlen($entry['ip_hash']));
        unset($_SERVER['REMOTE_ADDR']);
    }
}
