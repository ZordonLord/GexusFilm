<?php

declare(strict_types=1);

namespace App\Service;

use App\Exception\ServiceUnavailableException;
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;

final class UmamiSsoService
{
    public const DEFAULT_DASHBOARD_URL = '/analytics/';

    public function __construct(
        private ?ClientInterface $client = null,
        private ?string $apiBaseUrl = null,
        private ?string $username = null,
        private ?string $password = null,
        private ?string $dashboardUrl = null,
    ) {
    }

    public function isConfigured(): bool
    {
        return $this->apiBaseUrl() !== '' && $this->usernameValue() !== '' && $this->passwordValue() !== '';
    }

    /** @return array{token: string, dashboard_url: string} */
    public function createSession(): array
    {
        $baseUrl = $this->apiBaseUrl();
        $username = $this->usernameValue();
        $password = $this->passwordValue();

        if ($baseUrl === '' || $username === '' || $password === '') {
            throw new ServiceUnavailableException('Переход в Umami не настроен');
        }

        try {
            $client = $this->client ?? new Client([
                'timeout' => 5,
                'connect_timeout' => 3,
                'http_errors' => false,
            ]);
            $response = $client->request('POST', rtrim($baseUrl, '/') . '/api/auth/login', [
                'json' => ['username' => $username, 'password' => $password],
                'headers' => ['Accept' => 'application/json'],
            ]);
        } catch (\Throwable $exception) {
            error_log('Umami SSO login failed: ' . $exception::class);
            throw new ServiceUnavailableException('Umami временно недоступен');
        }

        $status = $response->getStatusCode();
        $body = json_decode((string) $response->getBody(), true);
        if ($status !== 200 || !is_array($body)) {
            error_log('Umami SSO login rejected with status ' . $status);
            throw new ServiceUnavailableException('Не удалось войти в Umami');
        }

        if (($body['requiresTwoFactor'] ?? false) === true) {
            throw new ServiceUnavailableException('В Umami включена двухфакторная аутентификация');
        }

        $token = $body['token'] ?? null;
        if (!is_string($token) || $token === '') {
            throw new ServiceUnavailableException('Umami не вернул токен сессии');
        }

        return [
            'token' => $token,
            'dashboard_url' => $this->dashboardUrlValue(),
        ];
    }

    private function apiBaseUrl(): string
    {
        return rtrim(trim($this->apiBaseUrl ?? env_value('UMAMI_SSO_API_URL', env_value('UMAMI_API_URL'))), '/');
    }

    private function usernameValue(): string
    {
        return trim($this->username ?? env_value('UMAMI_ADMIN_USERNAME'));
    }

    private function passwordValue(): string
    {
        return $this->password ?? env_value('UMAMI_ADMIN_PASSWORD');
    }

    private function dashboardUrlValue(): string
    {
        $url = trim($this->dashboardUrl ?? env_value('UMAMI_SSO_DASHBOARD_URL', self::DEFAULT_DASHBOARD_URL));
        if ($url === '') {
            return self::DEFAULT_DASHBOARD_URL;
        }

        if (!str_starts_with($url, '/') && !str_starts_with($url, 'https://')) {
            return self::DEFAULT_DASHBOARD_URL;
        }

        return $url;
    }
}
