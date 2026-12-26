<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\AuthSession;
use App\Service\AuthService;
use App\Service\PasswordResetService;
use App\Service\RegistrationService;

final class AuthController
{
    public function __construct(
        private AuthService $auth,
        private RegistrationService $registration,
        private PasswordResetService $passwordReset,
        private AuthSession $session,
    ) {
    }

    public function csrf(): array
    {
        return ['csrf_token' => $this->session->csrfToken()];
    }

    public function currentUser(): array
    {
        if (!$this->session->isAuthenticated()) {
            return ['user' => null];
        }

        return $this->profile();
    }

    /** @param array<string, mixed> $input */
    public function register(array $input, string $csrfToken): array
    {
        $this->session->verifyCsrf($csrfToken);
        return $this->registration->register($input, (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
    }

    /** @param array<string, mixed> $input */
    public function verifyEmail(array $input, string $csrfToken): array
    {
        $this->session->verifyCsrf($csrfToken);
        return $this->registration->verifyEmail($input);
    }

    /** @param array<string, mixed> $input */
    public function resendVerification(array $input, string $csrfToken): array
    {
        $this->session->verifyCsrf($csrfToken);
        return $this->registration->resendVerification($input, (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
    }

    /** @param array<string, mixed> $input */
    public function forgotPassword(array $input, string $csrfToken): array
    {
        $this->session->verifyCsrf($csrfToken);
        return $this->passwordReset->request($input, (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
    }

    /** @param array<string, mixed> $input */
    public function resetPassword(array $input, string $csrfToken): array
    {
        $this->session->verifyCsrf($csrfToken);
        return $this->passwordReset->reset($input);
    }

    /** @param array<string, mixed> $input */
    public function login(array $input, string $csrfToken): array
    {
        $this->session->verifyCsrf($csrfToken);
        $user = $this->auth->login($input);
        $sessionVersion = (int) ($user['session_version'] ?? 0);
        unset($user['session_version']);
        $this->session->authenticate($user['id'], $sessionVersion, true);

        return ['user' => $user, 'csrf_token' => $this->session->csrfToken()];
    }

    public function profile(): array
    {
        return ['user' => $this->auth->getProfile($this->session->requireUserId())];
    }

    public function settings(): array
    {
        return ['settings' => $this->auth->getSettings($this->session->requireUserId())];
    }

    /** @param array<string, mixed> $input */
    public function updateSettings(array $input, string $csrfToken): array
    {
        $this->session->verifyCsrf($csrfToken);

        return ['settings' => $this->auth->updateSettings($this->session->requireUserId(), $input)];
    }

    /** @param array<string, mixed> $input */
    public function deleteAccount(array $input, string $csrfToken): array
    {
        $this->session->verifyCsrf($csrfToken);
        $this->auth->deleteAccount($this->session->requireUserId(), $input);
        $this->session->logout();

        return ['status' => 'deleted'];
    }

    public function logout(string $csrfToken): array
    {
        $this->session->verifyCsrf($csrfToken);
        $this->session->logout();

        return ['status' => 'ok'];
    }
}
