<?php

declare(strict_types=1);

namespace App\Tests;

use App\Exception\ServiceUnavailableException;
use App\Exception\UnauthorizedException;
use App\Exception\ValidationException;
use App\Service\RegistrationService;
use App\Tests\Support\EmailSenderStub;
use App\Tests\Support\EmailVerificationRepositoryStub;
use App\Tests\Support\TurnstileVerifierStub;
use App\Tests\Support\UserRepositoryStub;
use PHPUnit\Framework\TestCase;

final class RegistrationServiceTest extends TestCase
{
    public function testRegistrationStoresUniqueEmailAndSendsOneTimeCode(): void
    {
        [$service, $users, $codes, $sender] = $this->createService();

        $result = $service->register([
            'email' => '  USER@Example.COM ',
            'password' => 'Aa1!bcde',
            'display_name' => '  User  ',
            'captcha_token' => 'valid-captcha',
            'consent_accepted' => true,
        ], '127.0.0.1');

        self::assertSame('accepted', $result['status']);
        self::assertNull($users->storedUser);
        self::assertSame('user@example.com', $codes->pendingRegistration['email']);
        self::assertSame('User', $codes->pendingRegistration['display_name']);
        self::assertTrue(password_verify('Aa1!bcde', $codes->pendingRegistration['password_hash']));
        self::assertMatchesRegularExpression('/\A[0-9]{6}\z/', $sender->codes['user@example.com']);
        self::assertTrue(password_verify($sender->codes['user@example.com'], $codes->pendingRegistration['code_hash']));
    }

    public function testRegistrationRequiresEveryPasswordCharacterClass(): void
    {
        $invalidPasswords = [
            'Aa1!abc',
            'lowercase1!',
            'UPPERCASE1!',
            'Aa!bcdef',
            'Aa1bcdef',
        ];

        foreach ($invalidPasswords as $password) {
            [$service, $users] = $this->createService();

            try {
                $service->register([
                    'email' => 'user@example.com',
                    'password' => $password,
                    'captcha_token' => 'valid-captcha',
                    'consent_accepted' => true,
                ], '127.0.0.1');
                self::fail("Expected password '{$password}' to be rejected.");
            } catch (ValidationException $exception) {
                self::assertSame('password', $exception->details[0]['field']);
            }

            self::assertNull($users->storedUser);
        }
    }

    public function testVerifiedDuplicateEmailIsNotRevealedAndSendsNotice(): void
    {
        [$service, $users, $codes, $sender] = $this->createService();
        $users->storedUser = [
            'id' => 7,
            'email' => 'user@example.com',
            'password_hash' => password_hash('existing-password', PASSWORD_ARGON2ID),
            'display_name' => null,
            'email_verified_at' => '2026-01-01 00:00:00+00',
        ];

        $result = $service->register([
            'email' => 'USER@example.com',
            'password' => 'Aa1!bcde',
            'captcha_token' => 'valid-captcha',
            'consent_accepted' => true,
        ], '127.0.0.1');

        self::assertSame('accepted', $result['status']);
        self::assertSame([], $sender->codes);
        self::assertSame(['user@example.com'], $sender->alreadyRegisteredNotices);
        self::assertTrue(password_verify('existing-password', $users->storedUser['password_hash']));
    }

    public function testRegistrationRequiresConsent(): void
    {
        [$service, $users, $codes, $sender] = $this->createService();

        try {
            $service->register([
                'email' => 'user@example.com',
                'password' => 'Aa1!bcde',
                'captcha_token' => 'valid-captcha',
            ], '127.0.0.1');
            self::fail('Expected registration without consent to be rejected.');
        } catch (ValidationException $exception) {
            self::assertSame('consent', $exception->details[0]['field']);
        }

        self::assertNull($users->storedUser);
        self::assertNull($codes->pendingRegistration);
        self::assertSame(0, $sender->sentCount);
    }

    public function testCaptchaIsRequiredBeforeCreatingAnAccount(): void
    {
        [$service, $users] = $this->createService(false);

        try {
            $service->register(['email' => 'user@example.com', 'password' => 'Aa1!bcde', 'consent_accepted' => true], '127.0.0.1');
            self::fail('Expected missing captcha to be rejected.');
        } catch (ValidationException $exception) {
            self::assertSame('captcha', $exception->details[0]['field']);
        }

        self::assertNull($users->storedUser);
    }

    public function testProductionRegistrationFailsClosedWithoutTurnstileConfig(): void
    {
        $users = new UserRepositoryStub();
        $codes = new EmailVerificationRepositoryStub($users);
        $service = new RegistrationService($users, $codes, new EmailSenderStub(), null, true);

        try {
            $service->register(['email' => 'user@example.com', 'password' => 'Aa1!bcde', 'consent_accepted' => true], '127.0.0.1');
            self::fail('Production registration must fail closed without Turnstile.');
        } catch (ServiceUnavailableException) {
            self::assertNull($codes->pendingRegistration);
            self::assertNull($users->storedUser);
        }
    }

    public function testDevelopmentRegistrationCanRunWithoutTurnstileKeys(): void
    {
        $users = new UserRepositoryStub();
        $codes = new EmailVerificationRepositoryStub($users);
        $sender = new EmailSenderStub();
        $service = new RegistrationService($users, $codes, $sender, null, false);

        $result = $service->register([
            'email' => 'user@example.com',
            'password' => 'Aa1!bcde',
            'consent_accepted' => true,
        ], '127.0.0.1');

        self::assertSame('accepted', $result['status']);
        self::assertSame(1, $sender->sentCount);
    }

    public function testHoneypotSilentlyRejectsBotSubmission(): void
    {
        [$service, $users, $codes, $sender] = $this->createService();

        $result = $service->register([
            'website' => 'https://spam.example',
            'email' => 'user@example.com',
            'password' => 'Aa1!bcde',
            'captcha_token' => 'valid-captcha',
            'consent_accepted' => true,
        ], '127.0.0.1');

        self::assertSame('accepted', $result['status']);
        self::assertNull($users->storedUser);
        self::assertNull($codes->pendingRegistration);
        self::assertSame(0, $sender->sentCount);
    }

    public function testVerificationConsumesTheCodeAndEnablesLogin(): void
    {
        [$service, $users, $codes, $sender] = $this->createService();
        $service->register([
            'email' => 'user@example.com',
            'password' => 'Aa1!bcde',
            'captcha_token' => 'valid-captcha',
            'consent_accepted' => true,
        ], '127.0.0.1');

        $result = $service->verifyEmail([
            'email' => 'USER@example.com',
            'code' => $sender->codes['user@example.com'],
            'password' => 'Aa1!bcde',
        ]);

        self::assertSame('verified', $result['status']);
        self::assertNotNull($users->storedUser['email_verified_at']);
        self::assertNull($codes->pendingRegistration);
        self::assertSame(
            'user@example.com',
            (new \App\Service\AuthService($users))->login([
                'email' => 'user@example.com',
                'password' => 'Aa1!bcde',
            ])['email'],
        );
    }

    public function testIncorrectVerificationCodeCountsTowardAttemptLimit(): void
    {
        [$service, , $codes, $sender] = $this->createService();
        $service->register([
            'email' => 'user@example.com',
            'password' => 'Aa1!bcde',
            'captcha_token' => 'valid-captcha',
            'consent_accepted' => true,
        ], '127.0.0.1');

        try {
            $service->verifyEmail([
                'email' => 'user@example.com',
                'code' => str_pad((string) (((int) $sender->codes['user@example.com'] + 1) % 1000000), 6, '0', STR_PAD_LEFT),
                'password' => 'Aa1!bcde',
            ]);
            self::fail('Expected an incorrect verification code to be rejected.');
        } catch (UnauthorizedException) {
            self::assertSame(1, $codes->failedAttempts);
        }
    }

    public function testEmailServiceMustBeConfiguredBeforeAcceptingRegistrations(): void
    {
        [$service, $users] = $this->createService(emailAvailable: false);

        $this->expectException(ServiceUnavailableException::class);
        try {
            $service->register([
                'email' => 'user@example.com',
                'password' => 'Aa1!bcde',
                'captcha_token' => 'valid-captcha',
                'consent_accepted' => true,
            ], '127.0.0.1');
        } finally {
            self::assertNull($users->storedUser);
        }
    }

    public function testVerificationCannotActivateAnotherPersonsChosenPassword(): void
    {
        [$service, $users, $codes, $sender] = $this->createService();
        $service->register([
            'email' => 'victim@example.com',
            'password' => 'Attacker1!',
            'captcha_token' => 'valid-captcha',
            'consent_accepted' => true,
        ], '127.0.0.1');
        $codes->allowIssue = false;

        try {
            $service->verifyEmail([
                'email' => 'victim@example.com',
                'code' => $sender->codes['victim@example.com'],
                'password' => 'Victim1!a',
            ]);
            self::fail('A verification code must be bound to the password in its pending registration.');
        } catch (UnauthorizedException) {
            self::assertSame(1, $codes->failedAttempts);
        }

        self::assertNull($users->storedUser);
    }

    public function testResendRequiresCaptchaAndPreservesPendingPassword(): void
    {
        [$service, , $codes, $sender] = $this->createService();
        $service->register([
            'email' => 'user@example.com',
            'password' => 'Aa1!bcde',
            'captcha_token' => 'valid-captcha',
            'consent_accepted' => true,
        ], '127.0.0.1');
        $passwordHash = $codes->pendingRegistration['password_hash'];

        $service->resendVerification([
            'email' => 'user@example.com',
            'captcha_token' => 'valid-captcha',
        ], '127.0.0.1');

        self::assertSame(2, $sender->sentCount);
        self::assertSame($passwordHash, $codes->pendingRegistration['password_hash']);
    }

    /** @return array{RegistrationService, UserRepositoryStub, EmailVerificationRepositoryStub, EmailSenderStub} */
    private function createService(bool $captchaAccepted = true, bool $emailAvailable = true): array
    {
        $users = new UserRepositoryStub();
        $codes = new EmailVerificationRepositoryStub($users);
        $sender = new EmailSenderStub($emailAvailable);
        $service = new RegistrationService(
            $users,
            $codes,
            $sender,
            new TurnstileVerifierStub($captchaAccepted),
            true,
        );

        return [$service, $users, $codes, $sender];
    }
}
