<?php

declare(strict_types=1);

namespace App\Tests;

use App\Exception\UnauthorizedException;
use App\Service\PasswordResetService;
use App\Tests\Support\EmailSenderStub;
use App\Tests\Support\PasswordResetRepositoryStub;
use App\Tests\Support\TurnstileVerifierStub;
use App\Tests\Support\UserRepositoryStub;
use PHPUnit\Framework\TestCase;

final class PasswordResetServiceTest extends TestCase
{
    public function testRequestSendsCodeForVerifiedAccountWithoutRevealingExistence(): void
    {
        [$service, $users, $requests, $sender] = $this->createService();
        $users->storedUser = [
            'id' => 7,
            'email' => 'user@example.com',
            'password_hash' => password_hash('old-password', PASSWORD_ARGON2ID),
            'display_name' => null,
            'email_verified_at' => '2026-01-01 00:00:00+00',
        ];

        $result = $service->request([
            'email' => ' USER@example.com ',
            'captcha_token' => 'valid-captcha',
        ], '127.0.0.1');

        self::assertSame('accepted', $result['status']);
        self::assertSame('user@example.com', $requests->issued['email']);
        self::assertMatchesRegularExpression('/\A[0-9]{6}\z/', $sender->passwordResetCodes['user@example.com']);
        self::assertTrue(password_verify($sender->passwordResetCodes['user@example.com'], $requests->issued['code_hash']));
    }

    public function testRequestForUnknownOrUnverifiedAccountStaysNeutralAndSendsNothing(): void
    {
        [$service, $users, $requests, $sender] = $this->createService();
        $users->storedUser = [
            'id' => 7,
            'email' => 'user@example.com',
            'password_hash' => password_hash('old-password', PASSWORD_ARGON2ID),
            'display_name' => null,
            'email_verified_at' => null,
        ];

        $result = $service->request([
            'email' => 'user@example.com',
            'captcha_token' => 'valid-captcha',
        ], '127.0.0.1');

        self::assertSame('accepted', $result['status']);
        self::assertNull($requests->issued);
        self::assertSame(0, $sender->sentCount);
    }

    public function testResetWithValidCodeUpdatesPassword(): void
    {
        [$service, $users, $requests] = $this->createService();
        $users->storedUser = null;
        $requests->activeCode = [
            'code_hash' => password_hash('123456', PASSWORD_ARGON2ID),
            'attempts' => 0,
        ];

        $result = $service->reset([
            'email' => 'USER@example.com',
            'code' => '123456',
            'password' => 'Aa1!bcde',
        ]);

        self::assertSame('reset', $result['status']);
        self::assertSame(1, $requests->consumeCalls);
        self::assertTrue(password_verify('Aa1!bcde', $requests->passwordHash));
    }

    public function testResetWithInvalidCodeIncrementsAttempts(): void
    {
        [$service, $users, $requests] = $this->createService();
        $users->storedUser = null;
        $requests->activeCode = [
            'code_hash' => password_hash('123456', PASSWORD_ARGON2ID),
            'attempts' => 0,
        ];

        try {
            $service->reset([
                'email' => 'user@example.com',
                'code' => '000000',
                'password' => 'Aa1!bcde',
            ]);
            self::fail('Expected invalid reset code to be rejected.');
        } catch (UnauthorizedException) {
            self::assertSame(1, $requests->attemptsIncremented);
            self::assertSame(0, $requests->consumeCalls);
        }
    }

    /** @return array{0: PasswordResetService, 1: UserRepositoryStub, 2: PasswordResetRepositoryStub, 3: EmailSenderStub} */
    private function createService(): array
    {
        $users = new UserRepositoryStub();
        $requests = new PasswordResetRepositoryStub();
        $sender = new EmailSenderStub();
        $service = new PasswordResetService(
            $users,
            $requests,
            $sender,
            new TurnstileVerifierStub(),
            true,
        );

        return [$service, $users, $requests, $sender];
    }
}
