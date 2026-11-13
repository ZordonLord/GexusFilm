<?php

declare(strict_types=1);

namespace App\Infrastructure\Security;

use App\Service\TurnstileVerifierInterface;
use GuzzleHttp\ClientInterface;
use Throwable;

final class CloudflareTurnstileVerifier implements TurnstileVerifierInterface
{
    /**
     * @param list<string> $allowedHostnames
     */
    public function __construct(
        private ClientInterface $client,
        private string $secretKey,
        private array $allowedHostnames,
    ) {
    }

    public function verify(string $token, string $remoteIp, string $expectedAction): bool
    {
        if ($token === '' || strlen($token) > 2048) {
            return false;
        }

        try {
            $payload = [
                'secret' => $this->secretKey,
                'response' => $token,
            ];
            if (filter_var($remoteIp, FILTER_VALIDATE_IP) !== false) {
                $payload['remoteip'] = $remoteIp;
            }

            $response = $this->client->request('POST', 'https://challenges.cloudflare.com/turnstile/v0/siteverify', [
                'form_params' => $payload,
                'connect_timeout' => 2,
                'timeout' => 5,
            ]);
            if ($response->getStatusCode() !== 200) {
                return false;
            }
            $result = json_decode((string) $response->getBody(), true, 16, JSON_THROW_ON_ERROR);
        } catch (Throwable $exception) {
            error_log('Turnstile verification failed: ' . $exception::class);
            return false;
        }

        if (!is_array($result) || ($result['success'] ?? false) !== true) {
            return false;
        }

        if (($result['action'] ?? null) !== $expectedAction) {
            return false;
        }

        return $this->allowedHostnames !== []
            && in_array($result['hostname'] ?? null, $this->allowedHostnames, true);
    }
}
