<?php

declare(strict_types=1);

namespace App\Tests;

use App\Exception\ForbiddenException;
use App\Exception\ReauthRequiredException;
use App\Exception\UnauthorizedException;
use App\Exception\ValidationException;
use App\Http\AuthSession;
use App\Service\AdminGuard;
use App\Tests\Support\AdminRepositoryStub;
use App\Tests\Support\UserRepositoryStub;
use PHPUnit\Framework\TestCase;

final class AdminGuardTest extends TestCase
{
    private string $sessionDirectory;
    private string|false $previousEnvironment;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousEnvironment = getenv('APP_ENV');
        putenv('APP_ENV=development');
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_abort();
        }
        session_id('');
        session_name('PHPSESSID');
        $this->sessionDirectory = sys_get_temp_dir() . DIRECTORY_SEPARATOR
            . 'gexusfilm-admin-test-session-' . bin2hex(random_bytes(6));
        mkdir($this->sessionDirectory, 0700, true);
        session_save_path($this->sessionDirectory);
        $_COOKIE['gexusfilm_session'] = 'test-cookie';
        $_SESSION = [];
    }

    protected function tearDown(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
        session_id('');
        unset($_COOKIE['gexusfilm_session']);
        if ($this->previousEnvironment === false) {
            putenv('APP_ENV');
        } else {
            putenv('APP_ENV=' . $this->previousEnvironment);
        }
        foreach (glob($this->sessionDirectory . DIRECTORY_SEPARATOR . 'sess_*') ?: [] as $path) {
            unlink($path);
        }
        rmdir($this->sessionDirectory);
        parent::tearDown();
    }

    /** @return array{guard: AdminGuard, users: UserRepositoryStub, admin: AdminRepositoryStub, session: AuthSession} */
    private function makeGuard(bool $verified = true, ?string $role = 'admin'): array
    {
        $users = new UserRepositoryStub();
        $users->storedUser = [
            'id' => 7,
            'email' => 'admin@example.com',
            'password_hash' => password_hash('correct-password', PASSWORD_ARGON2ID),
            'display_name' => 'Admin',
            'email_verified_at' => $verified ? '2026-01-01 00:00:00+00' : null,
            'session_version' => 0,
        ];
        $users->sessionVersion = 0;
        $admin = new AdminRepositoryStub();
        if ($role !== null) {
            $admin->roles[7] = $role;
        }
        $session = new AuthSession($users);
        $session->csrfToken();
        $session->authenticate(7, 0);

        return [
            'guard' => new AdminGuard($session, $admin, $users),
            'users' => $users,
            'admin' => $admin,
            'session' => $session,
        ];
    }

    public function testGuestIsRejectedWithUnauthorized(): void
    {
        $users = new UserRepositoryStub();
        $session = new AuthSession($users);
        $guard = new AdminGuard($session, new AdminRepositoryStub(), $users);

        $this->expectException(UnauthorizedException::class);
        $guard->requireAdmin();
    }

    public function testRegularUserAndRevokedRoleAreRejected(): void
    {
        $context = $this->makeGuard(true, null);

        try {
            $context['guard']->requireAdmin();
            self::fail('Expected regular user to be rejected.');
        } catch (ForbiddenException) {
            self::assertTrue(true);
        }

        $context['admin']->roles[7] = 'admin';
        self::assertSame('admin', $context['guard']->requireAdmin()['role']);

        unset($context['admin']->roles[7]);
        $this->expectException(ForbiddenException::class);
        $context['guard']->requireAdmin();
    }

    public function testUnverifiedEmailIsRejectedEvenWithRole(): void
    {
        $context = $this->makeGuard(false, 'admin');

        $this->expectException(ForbiddenException::class);
        $context['guard']->requireAdmin();
    }

    public function testModeratorCanAccessModerationButNotAdmin(): void
    {
        $context = $this->makeGuard(true, 'moderator');
        self::assertSame('moderator', $context['guard']->requireModerator()['role']);

        $this->expectException(ForbiddenException::class);
        $context['guard']->requireAdmin();
    }

    public function testReauthRequiresPasswordAndFreshMarker(): void
    {
        $context = $this->makeGuard(true, 'admin');
        $session = $context['session'];
        $token = $session->csrfToken();

        try {
            $context['guard']->requireAdminReauth();
            self::fail('Expected reauth to be required.');
        } catch (ReauthRequiredException) {
            self::assertFalse($context['guard']->isReauthFresh());
        }

        try {
            $context['guard']->reauthenticate(['password' => 'wrong'], $token);
            self::fail('Expected wrong password to be rejected.');
        } catch (ValidationException) {
            self::assertFalse($context['guard']->isReauthFresh());
        }

        $result = $context['guard']->reauthenticate(['password' => 'correct-password'], $token);
        self::assertGreaterThan(time(), $result['reauth_valid_until']);
        self::assertSame('admin', $context['guard']->requireAdminReauth()['role']);
    }

    public function testReauthRejectsInvalidCsrf(): void
    {
        $context = $this->makeGuard(true, 'moderator');
        $context['session']->csrfToken();

        $this->expectException(ForbiddenException::class);
        $context['guard']->reauthenticate(['password' => 'correct-password'], 'invalid');
    }
}
