<?php

declare(strict_types=1);

namespace App\Service;

use App\Exception\EmailNotVerifiedException;
use App\Exception\UnauthorizedException;
use App\Exception\ValidationException;
use App\Repository\UserRepositoryInterface;
use App\Repository\UserRoleReaderInterface;

final class AuthService
{
    private const PASSWORD_MAX_LENGTH = 1024;
    private const WATCH_TAB_ORDERS = ['official_first', 'search_first'];
    private const DUMMY_PASSWORD_HASH = '$argon2id$v=19$m=65536,t=4,p=1$OGoxbXkycHBZRDMvR2ZWVA$0H5m8y4zW4UvuThZQv9ER/VPnJtmRmHn1jPlZlooVNI';
    private const ROLES = ['user', 'moderator', 'admin'];

    public function __construct(
        private UserRepositoryInterface $users,
        private ?UserRoleReaderInterface $roles = null,
    ) {
    }

    /** @param array<string, mixed> $input
     *  @return array{id: int, email: string, display_name: ?string, watch_tab_order: string, role: string, session_version: int}
     */
    public function login(array $input): array
    {
        $email = $input['email'] ?? null;
        $password = $input['password'] ?? null;

        if (!is_string($email) || !is_string($password) || strlen($password) > self::PASSWORD_MAX_LENGTH) {
            throw new ValidationException('Укажите адрес электронной почты и пароль');
        }

        $email = strtolower(trim($email));
        $user = $this->users->findByEmail($email);

        if ($user === null) {
            password_verify($password, self::dummyPasswordHash());
            throw new UnauthorizedException('Неверный адрес электронной почты или пароль');
        }

        if (!password_verify($password, $user['password_hash'])) {
            throw new UnauthorizedException('Неверный адрес электронной почты или пароль');
        }

        if ($user['email_verified_at'] === null) {
            throw new EmailNotVerifiedException();
        }

        return $this->publicUser($user) + [
            'session_version' => (int) ($user['session_version'] ?? 0),
        ];
    }

    /** @return array{id: int, email: string, display_name: ?string, watch_tab_order: string, role: string} */
    public function getProfile(int $userId): array
    {
        $user = $this->users->findPublicById($userId);

        if ($user === null) {
            throw new UnauthorizedException('Требуется вход в аккаунт');
        }

        return $this->publicUser($user);
    }

    /** @return array{watch_tab_order: string} */
    public function getSettings(int $userId): array
    {
        return ['watch_tab_order' => $this->getProfile($userId)['watch_tab_order']];
    }

    /** @param array<string, mixed> $input
     *  @return array{watch_tab_order: string}
     */
    public function updateSettings(int $userId, array $input): array
    {
        $order = $input['watch_tab_order'] ?? null;

        if (!is_string($order) || !in_array($order, self::WATCH_TAB_ORDERS, true)) {
            throw new ValidationException('Выберите допустимый порядок вкладок');
        }

        $this->users->updateWatchTabOrder($userId, $order);

        return ['watch_tab_order' => $order];
    }

    /** @param array<string, mixed> $input */
    public function deleteAccount(int $userId, array $input): void
    {
        $password = $input['password'] ?? null;

        if (!is_string($password) || $password === '' || strlen($password) > self::PASSWORD_MAX_LENGTH) {
            throw new ValidationException('Введите пароль для подтверждения удаления');
        }

        $user = $this->users->findWithPasswordById($userId);

        if ($user === null) {
            throw new UnauthorizedException('Требуется вход в аккаунт');
        }

        if (!password_verify($password, $user['password_hash'])) {
            throw new ValidationException('Неверный пароль');
        }

        $this->users->deleteById($userId);
    }

    /** @param array<string, mixed> $user
     *  @return array{id: int, email: string, display_name: ?string, watch_tab_order: string, role: string}
     */
    private function publicUser(array $user): array
    {
        $role = $this->roles?->findRole((int) $user['id']) ?? 'user';

        return [
            'id' => (int) $user['id'],
            'email' => (string) $user['email'],
            'display_name' => $user['display_name'] === null ? null : (string) $user['display_name'],
            'watch_tab_order' => in_array($user['watch_tab_order'] ?? null, self::WATCH_TAB_ORDERS, true)
                ? (string) $user['watch_tab_order']
                : 'official_first',
            'role' => in_array($role, self::ROLES, true) ? $role : 'user',
        ];
    }

    private static function dummyPasswordHash(): string
    {
        // Фиктивный хэш выравнивает стоимость проверки для несуществующего email.
        return self::DUMMY_PASSWORD_HASH;
    }
}
