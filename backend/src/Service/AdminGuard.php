<?php

declare(strict_types=1);

namespace App\Service;

use App\Exception\ForbiddenException;
use App\Exception\ReauthRequiredException;
use App\Exception\UnauthorizedException;
use App\Exception\ValidationException;
use App\Http\AuthSession;
use App\Repository\AdminRepositoryInterface;
use App\Repository\UserRepositoryInterface;

final class AdminGuard
{
    public const REAUTH_TTL_SECONDS = 900;
    private const PASSWORD_MAX_LENGTH = 1024;

    public function __construct(
        private AuthSession $session,
        private AdminRepositoryInterface $admin,
        private UserRepositoryInterface $users,
    ) {
    }

    public function verifyCsrf(string $token): void
    {
        $this->session->verifyCsrf($token);
    }

    /** @return array{id: int, email: string, display_name: ?string, role: string} */
    public function requireAdmin(): array
    {
        return $this->requireRole(['admin']);
    }

    /** @return array{id: int, email: string, display_name: ?string, role: string} */
    public function requireModerator(): array
    {
        return $this->requireRole(['moderator', 'admin']);
    }

    /** @return array{id: int, email: string, display_name: ?string, role: string} */
    public function requireAdminReauth(): array
    {
        $actor = $this->requireAdmin();
        $this->assertFreshReauth();

        return $actor;
    }

    /** @return array{id: int, email: string, display_name: ?string, role: string} */
    public function requireModeratorReauth(): array
    {
        $actor = $this->requireModerator();
        $this->assertFreshReauth();

        return $actor;
    }

    public function isReauthFresh(): bool
    {
        if (!$this->session->isAuthenticated()) {
            return false;
        }

        $value = $_SESSION['admin_reauth_at'] ?? null;

        return is_int($value) && $value > time() - self::REAUTH_TTL_SECONDS;
    }

    /** @return array{reauth_valid_until: ?int} */
    public function reauthStatus(): array
    {
        $this->requireModerator();
        $value = $_SESSION['admin_reauth_at'] ?? null;
        $valid = is_int($value) && $value > time() - self::REAUTH_TTL_SECONDS;

        return ['reauth_valid_until' => $valid ? $value + self::REAUTH_TTL_SECONDS : null];
    }

    /** @param array<string, mixed> $input
     *  @return array{reauth_valid_until: int}
     */
    public function reauthenticate(array $input, string $csrfToken): array
    {
        $this->session->verifyCsrf($csrfToken);
        $actor = $this->requireModerator();
        $password = $input['password'] ?? null;

        if (!is_string($password) || $password === '' || strlen($password) > self::PASSWORD_MAX_LENGTH) {
            throw new ValidationException('Введите пароль для подтверждения');
        }

        $user = $this->users->findWithPasswordById($actor['id']);
        if ($user === null || !isset($user['password_hash']) || !password_verify($password, $user['password_hash'])) {
            throw new ValidationException('Неверный пароль');
        }

        $this->session->start();
        $_SESSION['admin_reauth_at'] = time();

        return ['reauth_valid_until' => time() + self::REAUTH_TTL_SECONDS];
    }

    /** @param list<string> $roles
     *  @return array{id: int, email: string, display_name: ?string, role: string}
     */
    private function requireRole(array $roles): array
    {
        $userId = $this->session->requireUserId();
        $user = $this->users->findWithPasswordById($userId);

        if ($user === null) {
            throw new UnauthorizedException('Требуется вход в аккаунт');
        }

        if (($user['email_verified_at'] ?? null) === null) {
            throw new ForbiddenException('Требуется подтверждённый адрес электронной почты');
        }

        $role = $this->admin->findRole($userId);
        if ($role === null || !in_array($role, $roles, true)) {
            throw new ForbiddenException('Недостаточно прав администратора');
        }

        return [
            'id' => (int) $user['id'],
            'email' => (string) $user['email'],
            'display_name' => $user['display_name'] === null ? null : (string) $user['display_name'],
            'role' => $role,
        ];
    }

    private function assertFreshReauth(): void
    {
        if (!$this->isReauthFresh()) {
            throw new ReauthRequiredException('Требуется повторное подтверждение пароля');
        }
    }
}
