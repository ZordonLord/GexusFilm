<?php

declare(strict_types=1);

namespace App\Tests;

use App\Exception\EmailNotVerifiedException;
use App\Exception\UnauthorizedException;
use App\Exception\ValidationException;
use App\Service\AuthService;
use App\Tests\Support\UserRepositoryStub;
use PHPUnit\Framework\TestCase;

final class AuthServiceTest extends TestCase
{
    public function testLoginReturnsSafeProfileAndRejectsWrongPassword(): void
    {
        $repository = new UserRepositoryStub();
        $repository->storedUser = [
            'id' => 7,
            'email' => 'user@example.com',
            'password_hash' => password_hash('correct-password', PASSWORD_ARGON2ID),
            'display_name' => 'User',
            'email_verified_at' => '2026-01-01 00:00:00+00',
        ];
        $service = new AuthService($repository);

        $user = $service->login(['email' => 'USER@example.com', 'password' => 'correct-password']);
        self::assertSame(7, $user['id']);
        self::assertArrayNotHasKey('password_hash', $user);

        $this->expectException(UnauthorizedException::class);
        $service->login(['email' => 'user@example.com', 'password' => 'wrong-password']);
    }

    public function testLoginRejectsCorrectPasswordUntilEmailIsVerified(): void
    {
        $repository = new UserRepositoryStub();
        $repository->storedUser = [
            'id' => 7,
            'email' => 'user@example.com',
            'password_hash' => password_hash('correct-password', PASSWORD_ARGON2ID),
            'display_name' => 'User',
            'email_verified_at' => null,
        ];
        $service = new AuthService($repository);

        $this->expectException(EmailNotVerifiedException::class);
        $service->login(['email' => 'user@example.com', 'password' => 'correct-password']);
    }

    public function testUnknownEmailAndWrongPasswordUseSamePublicError(): void
    {
        $repository = new UserRepositoryStub();
        $repository->storedUser = [
            'id' => 7,
            'email' => 'user@example.com',
            'password_hash' => password_hash('correct-password', PASSWORD_ARGON2ID),
            'display_name' => 'User',
            'email_verified_at' => '2026-01-01 00:00:00+00',
        ];
        $service = new AuthService($repository);

        try {
            $service->login(['email' => 'user@example.com', 'password' => 'wrong-password']);
            self::fail('Expected invalid credentials to be rejected.');
        } catch (UnauthorizedException $exception) {
            $knownEmailMessage = $exception->getMessage();
        }

        try {
            $service->login(['email' => 'missing@example.com', 'password' => 'wrong-password']);
            self::fail('Expected invalid credentials to be rejected.');
        } catch (UnauthorizedException $exception) {
            self::assertSame($knownEmailMessage, $exception->getMessage());
        }
    }

    public function testLoginRejectsOversizedPasswordBeforeHashVerification(): void
    {
        $service = new AuthService(new UserRepositoryStub());

        $this->expectException(ValidationException::class);
        $service->login([
            'email' => 'person@example.invalid',
            'password' => str_repeat('a', 1025),
        ]);
    }

    public function testSettingsDefaultAndUpdate(): void
    {
        $repository = new UserRepositoryStub();
        $repository->storedUser = [
            'id' => 7,
            'email' => 'user@example.com',
            'password_hash' => password_hash('correct-password', PASSWORD_ARGON2ID),
            'display_name' => 'User',
            'email_verified_at' => '2026-01-01 00:00:00+00',
        ];
        $service = new AuthService($repository);

        self::assertSame(['watch_tab_order' => 'official_first'], $service->getSettings(7));
        self::assertSame(['watch_tab_order' => 'search_first'], $service->updateSettings(7, [
            'watch_tab_order' => 'search_first',
        ]));
        self::assertSame(['watch_tab_order' => 'search_first'], $service->getSettings(7));

        $this->expectException(ValidationException::class);
        $service->updateSettings(7, ['watch_tab_order' => 'unknown']);
    }

    public function testDeleteAccountRequiresCorrectPassword(): void
    {
        $repository = new UserRepositoryStub();
        $repository->storedUser = [
            'id' => 7,
            'email' => 'user@example.com',
            'password_hash' => password_hash('correct-password', PASSWORD_ARGON2ID),
            'display_name' => 'User',
            'email_verified_at' => '2026-01-01 00:00:00+00',
        ];
        $service = new AuthService($repository);

        try {
            $service->deleteAccount(7, ['password' => 'wrong-password']);
            self::fail('Expected wrong password to be rejected.');
        } catch (ValidationException) {
            self::assertNotNull($repository->storedUser);
        }

        $service->deleteAccount(7, ['password' => 'correct-password']);
        self::assertNull($repository->storedUser);
    }
}
