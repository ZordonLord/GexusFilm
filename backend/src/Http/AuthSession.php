<?php

declare(strict_types=1);

namespace App\Http;

use App\Exception\UnauthorizedException;
use App\Repository\RememberTokenRepositoryInterface;
use App\Repository\UserRepositoryInterface;
use RuntimeException;
use Throwable;

final class AuthSession
{
    private const COOKIE_NAME = 'gexusfilm_session';
    private const REMEMBER_COOKIE_NAME = 'gexusfilm_remember';
    private const REMEMBER_TTL_DAYS = 30;

    public function __construct(
        private ?UserRepositoryInterface $users = null,
        private ?RememberTokenRepositoryInterface $rememberTokens = null,
    ) {
    }

    public function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.gc_maxlifetime', '7200');
        ini_set('session.cookie_httponly', '1');
        ini_set('session.cookie_samesite', 'Strict');

        session_name(self::COOKIE_NAME);
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => session_cookie_secure(),
            'httponly' => true,
            'samesite' => 'Strict',
        ]);

        if (!session_start()) {
            throw new RuntimeException('Session could not be started.');
        }

        header('Cache-Control: no-store, private');
        header('Pragma: no-cache');
    }

    public function isAuthenticated(): bool
    {
        $hasSessionCookie = isset($_COOKIE[self::COOKIE_NAME]);
        $hasRememberCookie = isset($_COOKIE[self::REMEMBER_COOKIE_NAME]);
        if (!$hasSessionCookie && !$hasRememberCookie) {
            return false;
        }

        $this->start();
        if ($this->isSessionAuthenticated()) {
            return true;
        }

        if ($hasRememberCookie && $this->restoreFromRememberCookie()) {
            return true;
        }

        $this->destroySession();

        return false;
    }

    public function csrfToken(): string
    {
        $this->start();
        if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['csrf_token'];
    }

    public function verifyCsrf(string $token): void
    {
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
        if ($origin !== '' && !is_allowed_request_origin($origin)) {
            throw new \App\Exception\ForbiddenException('Источник запроса не разрешён');
        }
        if ($origin === '' && app_environment() !== 'development') {
            throw new \App\Exception\ForbiddenException('Заголовок Origin обязателен');
        }

        $expected = $this->csrfToken();
        if ($token === '' || !hash_equals($expected, $token)) {
            throw new \App\Exception\ForbiddenException('Требуется действительный CSRF-токен');
        }
    }

    public function authenticate(int $userId, int $sessionVersion = 0, bool $remember = false): void
    {
        $this->start();
        if (!session_regenerate_id(true)) {
            throw new RuntimeException('Session ID could not be rotated.');
        }

        $_SESSION = [
            'user_id' => $userId,
            'session_version' => $sessionVersion,
            'csrf_token' => bin2hex(random_bytes(32)),
            'expires_at' => time() + 7200,
        ];

        if ($remember) {
            $this->issueRememberToken($userId, $sessionVersion);
        }
    }

    public function requireUserId(): int
    {
        $hasRememberCookie = isset($_COOKIE[self::REMEMBER_COOKIE_NAME]);
        $this->start();

        if ($this->isSessionAuthenticated()) {
            return (int) $_SESSION['user_id'];
        }

        if ($hasRememberCookie && $this->restoreFromRememberCookie()) {
            return (int) $_SESSION['user_id'];
        }

        $this->destroySession();
        throw new UnauthorizedException('Требуется вход в аккаунт');
    }

    public function logout(): void
    {
        $this->start();
        $this->revokeRememberTokenFromCookie();
        $this->clearRememberCookie();

        $_SESSION = [];
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $params['path'],
            'secure' => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => $params['samesite'],
        ]);
        session_destroy();
    }

    private function isSessionAuthenticated(): bool
    {
        $userId = $_SESSION['user_id'] ?? null;
        $expiresAt = $_SESSION['expires_at'] ?? null;

        return is_int($userId)
            && $userId > 0
            && is_int($expiresAt)
            && $expiresAt > time()
            && $this->sessionVersionMatches($userId);
    }

    private function restoreFromRememberCookie(): bool
    {
        if ($this->rememberTokens === null) {
            return false;
        }

        $cookie = $_COOKIE[self::REMEMBER_COOKIE_NAME] ?? null;
        if (!is_string($cookie) || $cookie === '') {
            $this->clearRememberCookie();
            return false;
        }

        $token = $this->rememberTokens->consume($cookie);
        if ($token === null) {
            $this->clearRememberCookie();
            return false;
        }

        $userId = $token['user_id'];
        $sessionVersion = $token['session_version'];

        if ($this->users !== null) {
            $currentVersion = $this->users->findSessionVersion($userId);
            if ($currentVersion === null || $currentVersion !== $sessionVersion) {
                $this->rememberTokens->revokeBySelector($token['selector']);
                $this->clearRememberCookie();
                return false;
            }
        }

        try {
            $this->authenticate($userId, $sessionVersion, false);
            $this->extendRememberToken($cookie, $token['selector']);
            return true;
        } catch (Throwable $exception) {
            error_log('Не удалось восстановить сессию по remember-cookie: ' . $exception->getMessage());
            $this->clearRememberCookie();
            return false;
        }
    }

    private function issueRememberToken(int $userId, int $sessionVersion): void
    {
        if ($this->rememberTokens === null) {
            return;
        }

        try {
            $issued = $this->rememberTokens->issue($userId, $sessionVersion, self::REMEMBER_TTL_DAYS);
            $this->setRememberCookie($issued['token'], $issued['expires_at']);
        } catch (Throwable $exception) {
            error_log('Не удалось выпустить remember-токен: ' . $exception->getMessage());
        }
    }

    private function extendRememberToken(string $cookieValue, string $selector): void
    {
        if ($this->rememberTokens === null) {
            return;
        }

        try {
            $expiresAt = $this->rememberTokens->extend($selector, self::REMEMBER_TTL_DAYS);
            if ($expiresAt !== null) {
                $this->setRememberCookie($cookieValue, $expiresAt);
            }
        } catch (Throwable $exception) {
            error_log('Не удалось продлить remember-токен: ' . $exception->getMessage());
        }
    }

    private function revokeRememberTokenFromCookie(): void
    {
        if ($this->rememberTokens === null) {
            return;
        }

        $cookie = $_COOKIE[self::REMEMBER_COOKIE_NAME] ?? null;
        if (!is_string($cookie) || $cookie === '') {
            return;
        }

        $parts = explode(':', $cookie, 2);
        if (count($parts) !== 2) {
            return;
        }

        try {
            $this->rememberTokens->revokeBySelector($parts[0]);
        } catch (Throwable $exception) {
            error_log('Не удалось отозвать remember-токен: ' . $exception->getMessage());
        }
    }

    private function setRememberCookie(string $value, int $expiresAt): void
    {
        if (headers_sent()) {
            return;
        }

        setcookie(self::REMEMBER_COOKIE_NAME, $value, [
            'expires' => $expiresAt,
            'path' => '/',
            'secure' => session_cookie_secure(),
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
    }

    private function clearRememberCookie(): void
    {
        unset($_COOKIE[self::REMEMBER_COOKIE_NAME]);
        if (headers_sent()) {
            return;
        }

        setcookie(self::REMEMBER_COOKIE_NAME, '', [
            'expires' => time() - 42000,
            'path' => '/',
            'secure' => session_cookie_secure(),
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
    }

    private function destroySession(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }

    private function sessionVersionMatches(int $userId): bool
    {
        if ($this->users === null) {
            return true;
        }

        $currentVersion = $this->users->findSessionVersion($userId);

        return $currentVersion !== null
            && $currentVersion === (int) ($_SESSION['session_version'] ?? 0);
    }
}
