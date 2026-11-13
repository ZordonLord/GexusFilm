<?php

declare(strict_types=1);

namespace App\Service;

use App\Exception\ServiceUnavailableException;
use App\Exception\UnauthorizedException;
use App\Exception\ValidationException;
use App\Repository\EmailVerificationRepositoryInterface;
use App\Repository\UserRepositoryInterface;

final class RegistrationService
{
    private const PASSWORD_MAX_BYTES = 1024;
    private const CODE_LENGTH = 6;
    private const CODE_TTL_SECONDS = 600;
    private const CODE_RESEND_COOLDOWN_SECONDS = 60;

    public function __construct(
        private UserRepositoryInterface $users,
        private EmailVerificationRepositoryInterface $verificationCodes,
        private EmailSenderInterface $emailSender,
        private ?TurnstileVerifierInterface $turnstile,
        private bool $captchaRequired,
    ) {
    }

    /** @param array<string, mixed> $input
     *  @return array{status: string, message: string}
     */
    public function register(array $input, string $remoteIp): array
    {
        if (!$this->emailSender->isAvailable()) {
            throw new ServiceUnavailableException('Email delivery is not configured', 30);
        }

        if ($this->isTrapFilled($input)) {
            return $this->acceptedResponse();
        }

        $this->verifyCaptcha($input, $remoteIp, 'register');
        [$email, $password, $displayName] = $this->validateRegistration($input);
        $user = $this->users->findByEmail($email);

        if ($user === null) {
            $code = $this->newCode();
            $issued = $this->verificationCodes->issueRegistration(
                $email,
                password_hash($password, PASSWORD_ARGON2ID),
                $displayName,
                password_hash($code, PASSWORD_ARGON2ID),
                self::CODE_TTL_SECONDS,
                self::CODE_RESEND_COOLDOWN_SECONDS,
            );

            if ($issued) {
                $this->emailSender->sendVerificationCode($email, $code);
            }
        }

        return $this->acceptedResponse();
    }

    /** @param array<string, mixed> $input
     *  @return array{status: string, message: string}
     */
    public function resendVerification(array $input, string $remoteIp): array
    {
        if (!$this->emailSender->isAvailable()) {
            throw new ServiceUnavailableException('Email delivery is not configured', 30);
        }

        if ($this->isTrapFilled($input)) {
            return $this->acceptedResponse();
        }

        $this->verifyCaptcha($input, $remoteIp, 'email');
        $email = $this->normalizedEmail($input['email'] ?? null);
        $user = $this->users->findByEmail($email);

        if ($user === null) {
            $code = $this->newCode();
            $issued = $this->verificationCodes->reissueCode(
                $email,
                password_hash($code, PASSWORD_ARGON2ID),
                self::CODE_TTL_SECONDS,
                self::CODE_RESEND_COOLDOWN_SECONDS,
            );

            if ($issued) {
                $this->emailSender->sendVerificationCode($email, $code);
            }
        }

        return $this->acceptedResponse();
    }

    /** @param array<string, mixed> $input
     *  @return array{status: string, message: string}
     */
    public function verifyEmail(array $input): array
    {
        $email = $this->normalizedEmail($input['email'] ?? null);
        $code = $input['code'] ?? null;
        if (!is_string($code) || preg_match('/\A[0-9]{6}\z/', $code) !== 1) {
            throw new ValidationException('Укажите шестизначный код подтверждения', [
                ['field' => 'code', 'issue' => 'format'],
            ]);
        }
        $password = $this->validatePassword($input['password'] ?? null);

        $user = $this->users->findByEmail($email);
        $storedCode = $user === null ? $this->verificationCodes->findActiveCode($email) : null;

        if (
            $user !== null
            || $storedCode === null
            || !password_verify($code, $storedCode['code_hash'])
            || !password_verify($password, $storedCode['password_hash'])
        ) {
            if ($storedCode !== null) {
                $this->verificationCodes->incrementAttempts($email);
            }
            throw new UnauthorizedException('Код или пароль неверен, срок действия истёк либо код уже использован');
        }

        if (!$this->verificationCodes->consumeAndCreateUser($email, $storedCode['code_hash'])) {
            throw new UnauthorizedException('Код или пароль неверен, срок действия истёк либо код уже использован');
        }

        return [
            'status' => 'verified',
            'message' => 'Адрес электронной почты подтверждён. Теперь можно войти.',
        ];
    }

    private function newCode(): string
    {
        return str_pad((string) random_int(0, 999999), self::CODE_LENGTH, '0', STR_PAD_LEFT);
    }

    /** @param array<string, mixed> $input */
    private function verifyCaptcha(array $input, string $remoteIp, string $expectedAction): void
    {
        $token = $input['captcha_token'] ?? null;
        if (!is_string($token)) {
            $token = '';
        }

        if ($this->turnstile === null && !$this->captchaRequired) {
            return;
        }

        if ($this->turnstile === null) {
            throw new ServiceUnavailableException('Bot protection is not configured', 30);
        }

        if (!$this->turnstile->verify($token, $remoteIp, $expectedAction)) {
            throw new ValidationException('Подтвердите, что вы не робот, и повторите попытку', [
                ['field' => 'captcha', 'issue' => 'invalid'],
            ]);
        }
    }

    /** @param array<string, mixed> $input */
    private function isTrapFilled(array $input): bool
    {
        return isset($input['website']) && (!is_string($input['website']) || trim($input['website']) !== '');
    }

    /** @param array<string, mixed> $input
     *  @return array{0: string, 1: string, 2: ?string}
     */
    private function validateRegistration(array $input): array
    {
        $emailInput = $input['email'] ?? null;
        $password = $input['password'] ?? null;
        $displayName = $input['display_name'] ?? null;
        $details = [];

        try {
            $email = $this->normalizedEmail($emailInput);
        } catch (ValidationException) {
            $email = '';
            $details[] = ['field' => 'email', 'issue' => 'invalid'];
        }

        try {
            $password = $this->validatePassword($password);
        } catch (ValidationException) {
            $details[] = ['field' => 'password', 'issue' => 'complexity'];
        }

        if ($displayName !== null && (!is_string($displayName) || mb_strlen(trim($displayName)) > 80)) {
            $details[] = ['field' => 'display_name', 'issue' => 'invalid'];
        }

        if ($details !== []) {
            throw new ValidationException('Проверьте данные регистрации', $details);
        }

        return [
            $email,
            $password,
            is_string($displayName) && trim($displayName) !== '' ? trim($displayName) : null,
        ];
    }

    private function normalizedEmail(mixed $email): string
    {
        if (!is_string($email) || strlen($email) > 254 || filter_var(trim($email), FILTER_VALIDATE_EMAIL) === false) {
            throw new ValidationException('Укажите корректный адрес электронной почты', [
                ['field' => 'email', 'issue' => 'invalid'],
            ]);
        }

        return strtolower(trim($email));
    }

    private function validatePassword(mixed $password): string
    {
        if (!is_string($password) || strlen($password) > self::PASSWORD_MAX_BYTES || mb_strlen($password) < 8) {
            throw new ValidationException('Пароль не соответствует требованиям', [
                ['field' => 'password', 'issue' => 'complexity'],
            ]);
        }

        foreach (['/\p{Lu}/u', '/\p{Ll}/u', '/\p{N}/u', '/[\p{P}\p{S}]/u'] as $requirement) {
            if (preg_match($requirement, $password) !== 1) {
                throw new ValidationException('Пароль не соответствует требованиям', [
                    ['field' => 'password', 'issue' => 'complexity'],
                ]);
            }
        }

        return $password;
    }

    /** @return array{status: string, message: string} */
    private function acceptedResponse(): array
    {
        return [
            'status' => 'accepted',
            'message' => 'Если адрес можно зарегистрировать, мы отправили код подтверждения. Если аккаунт уже есть, войдите; повторный код можно запросить через минуту.',
        ];
    }
}
