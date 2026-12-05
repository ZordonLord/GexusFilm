<?php

declare(strict_types=1);

namespace App\Service;

use App\Exception\ServiceUnavailableException;
use App\Exception\UnauthorizedException;
use App\Exception\ValidationException;
use App\Repository\PasswordResetRepositoryInterface;
use App\Repository\UserRepositoryInterface;

final class PasswordResetService
{
    private const CODE_LENGTH = 6;
    private const CODE_TTL_SECONDS = 600;
    private const CODE_RESEND_COOLDOWN_SECONDS = 60;

    public function __construct(
        private UserRepositoryInterface $users,
        private PasswordResetRepositoryInterface $requests,
        private EmailSenderInterface $emailSender,
        private ?TurnstileVerifierInterface $turnstile,
        private bool $captchaRequired,
    ) {
    }

    /** @param array<string, mixed> $input
     *  @return array{status: string, message: string}
     */
    public function request(array $input, string $remoteIp): array
    {
        if (!$this->emailSender->isAvailable()) {
            throw new ServiceUnavailableException('Email delivery is not configured', 30);
        }

        if ($this->isTrapFilled($input)) {
            return $this->acceptedResponse();
        }

        $this->verifyCaptcha($input, $remoteIp, 'forgot');
        $email = $this->normalizedEmail($input['email'] ?? null);
        $user = $this->users->findByEmail($email);

        if ($user !== null && $user['email_verified_at'] !== null) {
            $code = $this->newCode();
            $issued = $this->requests->issue(
                $email,
                password_hash($code, PASSWORD_ARGON2ID),
                self::CODE_TTL_SECONDS,
                self::CODE_RESEND_COOLDOWN_SECONDS,
            );

            if ($issued) {
                $this->emailSender->sendPasswordResetCode($email, $code);
            }
        }

        return $this->acceptedResponse();
    }

    /** @param array<string, mixed> $input
     *  @return array{status: string, message: string}
     */
    public function reset(array $input): array
    {
        $email = $this->normalizedEmail($input['email'] ?? null);
        $code = $input['code'] ?? null;
        if (!is_string($code) || preg_match('/\A[0-9]{6}\z/', $code) !== 1) {
            throw new ValidationException('Укажите шестизначный код сброса пароля', [
                ['field' => 'code', 'issue' => 'format'],
            ]);
        }
        $password = PasswordPolicy::validate($input['password'] ?? null);

        $storedCode = $this->requests->findActiveCode($email);
        if ($storedCode === null || !password_verify($code, $storedCode['code_hash'])) {
            if ($storedCode !== null) {
                $this->requests->incrementAttempts($email);
            }
            throw new UnauthorizedException('Код неверен, срок действия истёк либо код уже использован');
        }

        if (
            !$this->requests->consumeAndResetPassword(
                $email,
                $storedCode['code_hash'],
                password_hash($password, PASSWORD_ARGON2ID),
            )
        ) {
            throw new UnauthorizedException('Код неверен, срок действия истёк либо код уже использован');
        }

        return [
            'status' => 'reset',
            'message' => 'Пароль изменён. Войдите с новым паролем.',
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

    private function normalizedEmail(mixed $email): string
    {
        if (!is_string($email) || strlen($email) > 254 || filter_var(trim($email), FILTER_VALIDATE_EMAIL) === false) {
            throw new ValidationException('Укажите корректный адрес электронной почты', [
                ['field' => 'email', 'issue' => 'invalid'],
            ]);
        }

        return strtolower(trim($email));
    }

    /** @return array{status: string, message: string} */
    private function acceptedResponse(): array
    {
        return [
            'status' => 'accepted',
            'message' => 'Если для этого адреса есть подтверждённый аккаунт, мы отправили код сброса пароля.',
        ];
    }
}
