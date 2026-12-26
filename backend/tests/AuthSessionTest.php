<?php

declare(strict_types=1);

namespace App\Tests;

use App\Exception\ForbiddenException;
use App\Exception\UnauthorizedException;
use App\Http\AuthSession;
use App\Tests\Support\RememberTokenRepositoryStub;
use App\Tests\Support\UserRepositoryStub;
use PHPUnit\Framework\TestCase;

final class AuthSessionTest extends TestCase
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
        $this->sessionDirectory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gexusfilm-test-session-' . bin2hex(random_bytes(6));
        mkdir($this->sessionDirectory, 0700, true);
        session_save_path($this->sessionDirectory);
        $_COOKIE['gexusfilm_session'] = 'test-cookie';
        unset($_COOKIE['gexusfilm_remember']);
        $_SESSION = [];
    }

    protected function tearDown(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
        session_id('');
        unset($_COOKIE['gexusfilm_session']);
        unset($_COOKIE['gexusfilm_remember']);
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

    public function testCsrfTokenIsRequiredAndComparedSafely(): void
    {
        $session = new AuthSession();
        $token = $session->csrfToken();
        $session->verifyCsrf($token);

        $this->expectException(ForbiddenException::class);
        $session->verifyCsrf('invalid-token');
    }

    public function testLoginRotatesSessionAndStoresOnlyUserIdentity(): void
    {
        $session = new AuthSession();
        $session->csrfToken();
        $previousSessionId = session_id();

        $session->authenticate(42);

        self::assertNotSame($previousSessionId, session_id());
        self::assertSame(42, $session->requireUserId());
        self::assertArrayNotHasKey('password', $_SESSION);
    }

    public function testSessionIsRejectedWhenPasswordResetIncrementsVersion(): void
    {
        $users = new UserRepositoryStub();
        $users->storedUser = [
            'id' => 42,
            'email' => 'user@example.com',
            'password_hash' => 'hash',
            'display_name' => null,
            'email_verified_at' => '2026-01-01 00:00:00+00',
            'session_version' => 1,
        ];
        $users->sessionVersion = 1;
        $session = new AuthSession($users);
        $session->csrfToken();
        $session->authenticate(42, 1);

        self::assertSame(42, $session->requireUserId());

        $users->sessionVersion = 2;

        self::assertFalse($session->isAuthenticated());
    }

    public function testAnonymousSessionCannotReadUserIdentity(): void
    {
        $session = new AuthSession();

        $this->expectException(UnauthorizedException::class);
        $session->requireUserId();
    }

    public function testExpiredSessionCannotReadUserIdentity(): void
    {
        $session = new AuthSession();
        $session->csrfToken();
        $_SESSION['user_id'] = 42;
        $_SESSION['expires_at'] = time() - 1;

        $this->expectException(UnauthorizedException::class);
        $session->requireUserId();
    }

    public function testRememberTokenRestoresSessionAfterBrowserRestart(): void
    {
        $users = $this->makeUsers(42);
        $tokens = new RememberTokenRepositoryStub();
        $session = new AuthSession($users, $tokens);
        $session->csrfToken();
        $session->authenticate(42, 0, true);

        self::assertCount(1, $tokens->issued);
        $rememberToken = $tokens->issued[0]['token'];

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
        session_id('');
        $_SESSION = [];
        unset($_COOKIE['gexusfilm_session']);
        $_COOKIE['gexusfilm_remember'] = $rememberToken;

        $restored = new AuthSession($users, $tokens);

        self::assertTrue($restored->isAuthenticated());
        self::assertSame(42, $restored->requireUserId());
        self::assertCount(1, $tokens->issued);
        self::assertContains($tokens->issued[0]['selector'], $tokens->extended);
        self::assertArrayHasKey($tokens->issued[0]['selector'], $tokens->tokens);
    }

    public function testRequireUserIdRestoresFromRememberCookie(): void
    {
        $users = $this->makeUsers(7);
        $tokens = new RememberTokenRepositoryStub();
        $issued = $tokens->issue(7, 0);

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
        session_id('');
        $_SESSION = [];
        unset($_COOKIE['gexusfilm_session']);
        $_COOKIE['gexusfilm_remember'] = $issued['token'];

        $session = new AuthSession($users, $tokens);

        self::assertSame(7, $session->requireUserId());
        self::assertCount(1, $tokens->issued);
        self::assertContains($issued['selector'], $tokens->extended);
    }

    public function testExpiredRememberTokenIsRejectedAndCleared(): void
    {
        $users = $this->makeUsers(42);
        $tokens = new RememberTokenRepositoryStub();
        $issued = $tokens->issue(42, 0);
        $tokens->tokens[$issued['selector']]['expires_at'] = time() - 1;
        $_COOKIE['gexusfilm_remember'] = $issued['token'];

        $session = new AuthSession($users, $tokens);

        self::assertFalse($session->isAuthenticated());
        self::assertArrayNotHasKey($issued['selector'], $tokens->tokens);
        self::assertArrayNotHasKey('gexusfilm_remember', $_COOKIE);
    }

    public function testRememberTokenIsRejectedAfterSessionVersionBump(): void
    {
        $users = $this->makeUsers(42);
        $tokens = new RememberTokenRepositoryStub();
        $issued = $tokens->issue(42, 0);
        $users->sessionVersion = 1;
        $_COOKIE['gexusfilm_remember'] = $issued['token'];

        $session = new AuthSession($users, $tokens);

        self::assertFalse($session->isAuthenticated());
        self::assertArrayNotHasKey($issued['selector'], $tokens->tokens);
        self::assertArrayNotHasKey('gexusfilm_remember', $_COOKIE);
    }

    public function testLogoutRevokesRememberTokenAndClearsCookie(): void
    {
        $users = $this->makeUsers(42);
        $tokens = new RememberTokenRepositoryStub();
        $session = new AuthSession($users, $tokens);
        $session->csrfToken();
        $session->authenticate(42, 0, true);
        $issued = $tokens->issued[0];
        $_COOKIE['gexusfilm_remember'] = $issued['token'];

        $session->logout();

        self::assertArrayNotHasKey($issued['selector'], $tokens->tokens);
        self::assertContains($issued['selector'], $tokens->revoked);
        self::assertArrayNotHasKey('gexusfilm_remember', $_COOKIE);
    }

    private function makeUsers(int $id): UserRepositoryStub
    {
        $users = new UserRepositoryStub();
        $users->storedUser = [
            'id' => $id,
            'email' => 'user@example.com',
            'password_hash' => 'hash',
            'display_name' => null,
            'email_verified_at' => '2026-01-01 00:00:00+00',
            'session_version' => 0,
        ];
        $users->sessionVersion = 0;

        return $users;
    }

    public function testProductionCsrfRequiresOriginHeader(): void
    {
        putenv('APP_ENV=production');
        unset($_SERVER['HTTP_ORIGIN']);
        $_SERVER['HTTP_HOST'] = 'gexusfilm.net';
        $session = new AuthSession();

        $this->expectException(ForbiddenException::class);
        $session->verifyCsrf('token');
    }

    public function testProductionCsrfRejectsForeignOrigin(): void
    {
        putenv('APP_ENV=production');
        $_SERVER['HTTP_ORIGIN'] = 'https://evil.example';
        $_SERVER['HTTP_HOST'] = 'gexusfilm.net';
        $session = new AuthSession();

        $this->expectException(ForbiddenException::class);
        $session->verifyCsrf('token');
    }
}
